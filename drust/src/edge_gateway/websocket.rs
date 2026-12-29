//! WebSocket upgrades for shared ports (Rules → Port Share).
//!
//! The ordinary proxy forwards a request and its answer. An upgrade instead
//! turns the connection into a two-way byte stream, so it is joined to the
//! app's own connection until either side closes.

use std::{sync::OnceLock, time::Duration};

use axum::{
    body::Body,
    http::{HeaderMap, HeaderName, HeaderValue, Method, Request, Response, StatusCode, header},
};
use hyper_util::rt::TokioIo;
use tokio::sync::Semaphore;

/// An upgraded connection no longer counts towards the listener's limit, so
/// open WebSockets have one of their own.
const MAX_OPEN: usize = 10_000;

fn permits() -> &'static Semaphore {
    static PERMITS: OnceLock<Semaphore> = OnceLock::new();
    PERMITS.get_or_init(|| Semaphore::new(MAX_OPEN))
}

/// Whether the client asks for a WebSocket over HTTP/1.1. Other protocols are
/// not joined: `h2c` would let a client talk past the firewall and the rules.
pub(crate) fn is_upgrade(request: &Request<Body>) -> bool {
    let has = |name: HeaderName, token: &str| {
        request.headers().get_all(name).iter().any(|value| {
            value
                .to_str()
                .is_ok_and(|value| value.split(',').any(|part| part.trim().eq_ignore_ascii_case(token)))
        })
    };
    request.method() == Method::GET && has(header::CONNECTION, "upgrade") && has(header::UPGRADE, "websocket")
}

/// Opens the same WebSocket at `http://127.0.0.1:{port}` and joins the two.
/// An app that refuses gets its own answer passed on.
pub(crate) async fn forward(
    client: &reqwest::Client,
    port: u16,
    mut request: Request<Body>,
    timeout: Duration,
) -> Result<Response<Body>, String> {
    let permit = permits()
        .try_acquire()
        .map_err(|_| format!("too many open WebSockets ({MAX_OPEN})"))?;
    let path = request.uri().path_and_query().map_or("/", |value| value.as_str());
    let target = format!("http://127.0.0.1:{port}{path}");
    let headers = request_headers(request.headers());
    let visitor = hyper::upgrade::on(&mut request);

    let answer = tokio::time::timeout(timeout, client.get(target).headers(headers).send())
        .await
        .map_err(|_| format!("upstream did not respond within {}s", timeout.as_secs()))?
        .map_err(|error| format!("upstream request failed: {error}"))?;

    let status = answer.status();
    let switching = status == StatusCode::SWITCHING_PROTOCOLS;
    let mut headers = answer.headers().clone();
    headers.remove(header::TRANSFER_ENCODING);
    if !switching {
        headers.remove(header::CONNECTION);
    }

    let body = if switching {
        tokio::spawn(async move {
            let _permit = permit;
            let (visitor, app) = match tokio::try_join!(
                async { visitor.await.map_err(|error| error.to_string()) },
                async { answer.upgrade().await.map_err(|error| error.to_string()) },
            ) {
                Ok(both) => both,
                Err(error) => {
                    tracing::debug!(port, %error, "websocket upgrade failed");
                    return;
                }
            };
            let (mut visitor, mut app) = (TokioIo::new(visitor), app);
            if let Err(error) = tokio::io::copy_bidirectional(&mut visitor, &mut app).await {
                tracing::debug!(port, %error, "websocket ended with an error");
            }
        });
        Body::empty()
    } else {
        Body::from_stream(answer.bytes_stream())
    };

    let mut response = Response::new(body);
    *response.status_mut() = status;
    *response.headers_mut() = headers;
    Ok(response)
}

/// What the app gets: everything but the connection's own headers, plus the
/// host and scheme that the visitor used, as the ordinary proxy sends them.
fn request_headers(from: &HeaderMap) -> HeaderMap {
    let mut headers = from.clone();
    for name in [header::HOST, header::CONTENT_LENGTH, header::TRANSFER_ENCODING] {
        headers.remove(name);
    }
    headers.insert(header::CONNECTION, HeaderValue::from_static("Upgrade"));
    headers.insert(header::UPGRADE, HeaderValue::from_static("websocket"));
    let https = from.get("x-forwarded-proto").is_some_and(|value| value.as_bytes().eq_ignore_ascii_case(b"https"));
    headers.insert("x-forwarded-proto", HeaderValue::from_static(if https { "https" } else { "http" }));
    if let Some(host) = from.get(header::HOST) {
        headers.insert("x-forwarded-host", host.clone());
    }
    headers
}

#[cfg(test)]
mod tests {
    use super::*;
    use axum::{
        Router,
        extract::ws::{WebSocketUpgrade, WebSocket},
        routing::any,
    };
    use tokio::io::{AsyncReadExt, AsyncWriteExt};

    async fn listen(router: Router) -> u16 {
        let listener = tokio::net::TcpListener::bind("127.0.0.1:0").await.unwrap();
        let port = listener.local_addr().unwrap().port();
        tokio::spawn(async move { axum::serve(listener, router).await.unwrap() });
        port
    }

    /// A gateway in front of `port`, with only this module in between.
    async fn gateway(port: u16) -> u16 {
        let client = reqwest::Client::new();
        listen(Router::new().fallback(move |request: Request<Body>| {
            let client = client.clone();
            async move {
                assert!(is_upgrade(&request));
                forward(&client, port, request, Duration::from_secs(5)).await.unwrap()
            }
        }))
        .await
    }

    async fn open(port: u16, path: &str) -> (tokio::net::TcpStream, String) {
        let mut stream = tokio::net::TcpStream::connect(("127.0.0.1", port)).await.unwrap();
        let request = format!(
            "GET {path} HTTP/1.1\r\nHost: shop.test\r\nConnection: keep-alive, Upgrade\r\nUpgrade: websocket\r\n\
             Sec-WebSocket-Version: 13\r\nSec-WebSocket-Key: dGhlIHNhbXBsZSBub25jZQ==\r\n\r\n"
        );
        stream.write_all(request.as_bytes()).await.unwrap();
        let mut head = Vec::new();
        while !head.ends_with(b"\r\n\r\n") {
            head.push(stream.read_u8().await.unwrap());
        }
        (stream, String::from_utf8(head).unwrap().to_ascii_lowercase())
    }

    #[tokio::test]
    async fn frames_pass_both_ways() {
        async fn echo(mut socket: WebSocket) {
            while let Some(Ok(message)) = socket.recv().await {
                if socket.send(message).await.is_err() {
                    break;
                }
            }
        }
        let app = listen(Router::new().route("/app/key", any(|ws: WebSocketUpgrade| async { ws.on_upgrade(echo) }))).await;
        let (mut stream, head) = open(gateway(app).await, "/app/key?protocol=7").await;

        assert!(head.starts_with("http/1.1 101"), "{head}");
        assert!(head.contains("sec-websocket-accept: s3pplmbitxaq9kygzzhzrbk+xoo="), "{head}");
        // A masked text frame "hi" (mask 0) comes back unmasked.
        stream.write_all(&[0x81, 0x82, 0, 0, 0, 0, b'h', b'i']).await.unwrap();
        let mut frame = [0u8; 4];
        stream.read_exact(&mut frame).await.unwrap();
        assert_eq!(frame, [0x81, 0x02, b'h', b'i']);
    }

    #[tokio::test]
    async fn a_refusal_of_the_app_is_passed_on() {
        let app = listen(Router::new()).await;
        let (_stream, head) = open(gateway(app).await, "/nothing").await;
        assert!(head.starts_with("http/1.1 404"), "{head}");
    }

    #[test]
    fn only_websockets_are_upgraded() {
        let request = |method: &str, connection: &str, upgrade: &str| {
            Request::builder().method(method).header("connection", connection).header("upgrade", upgrade).body(Body::empty()).unwrap()
        };
        assert!(is_upgrade(&request("GET", "keep-alive, Upgrade", "WebSocket")));
        assert!(!is_upgrade(&request("GET", "Upgrade", "h2c")));
        assert!(!is_upgrade(&request("GET", "close", "websocket")));
        assert!(!is_upgrade(&request("POST", "Upgrade", "websocket")));
    }
}
