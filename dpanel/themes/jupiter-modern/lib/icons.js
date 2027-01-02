/**
 * Line icons of this theme, 24x24. Lines take the text colour; class "a" is the blue
 * accent, "b" + "w" a blue badge with a white sign. Keys are panel route names.
 */
const badge = (sign) => `<circle class="b" cx="18" cy="17.5" r="4.25"/><path class="w" d="${sign}"/>`;
const PLUS = badge('M18 15.6v3.8M16.1 17.5h3.8');
const CHECK = badge('m16.2 17.6 1.3 1.3 2.4-2.6');
const RIGHT = badge('M16.1 17.5h3.6m-1.5-1.6 1.6 1.6-1.6 1.6');
const STOP = badge('m16.6 16.1 2.8 2.8');
const CLOCK = badge('M18 15.7v1.9l1.2.8');
const LOCK = '<rect class="b" x="14.5" y="16" width="7" height="5.5" rx="1.2"/><path class="a" d="M16.2 16v-1.3a1.8 1.8 0 0 1 3.6 0V16"/>';

const WINDOW = '<rect x="2.75" y="4" width="18.5" height="15.5" rx="2.5"/><path d="M2.75 8.5h18.5M5.6 6.3h.01M7.8 6.3h.01"/>';
const FOLDER = '<path d="M2.75 17.5v-11A1.75 1.75 0 0 1 4.5 4.75h4.2l2.2 2.5h8.6a1.75 1.75 0 0 1 1.75 1.75v8.5a1.75 1.75 0 0 1-1.75 1.75h-15a1.75 1.75 0 0 1-1.75-1.75Z"/>';
const DB = '<ellipse cx="11.5" cy="5.5" rx="7.5" ry="2.75"/><path d="M4 5.5v13c0 1.5 3.4 2.75 7.5 2.75S19 20 19 18.5v-13M4 10c0 1.5 3.4 2.75 7.5 2.75S19 11.5 19 10M4 14.3c0 1.5 3.4 2.75 7.5 2.75s7.5-1.25 7.5-2.75"/>';
const MAIL = '<rect x="2.75" y="4.75" width="18.5" height="14.5" rx="2.25"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/>';
const SERVER = '<rect x="2.75" y="4" width="18.5" height="6.75" rx="1.75"/><rect x="2.75" y="13.25" width="18.5" height="6.75" rx="1.75"/>';
const USER = '<circle cx="10.5" cy="7.5" r="3.75"/><path d="M3.5 20c.5-4 3.3-6 7-6 1.4 0 2.7.3 3.7.8"/>';
const TERMINAL = '<rect x="2.75" y="4" width="18.5" height="15.5" rx="2.5"/><path d="m6.5 9 3 2.75-3 2.75M11.5 15h3"/>';
const LIST = '<rect x="3.5" y="3.5" width="17" height="17" rx="2.5"/><path d="M7.25 8.25h9.5M7.25 12h5.5M7.25 15.75h4"/>';
const GLOBE = '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.5 3.8 5.5 3.8 9s-1.2 6.5-3.8 9c-2.6-2.5-3.8-5.5-3.8-9S9.4 5.5 12 3Z"/>';
const SHIELD = '<path d="M12 2.75 4.5 5.5v5.75c0 4.7 3 8.2 7.5 10 4.5-1.8 7.5-5.3 7.5-10V5.5L12 2.75Z"/>';
const PULSE = '<path class="a" d="M6 13.75h2.75l1.75-3.5 2.75 5.5 1.5-2H18"/>';
const GRID = '<rect x="3.25" y="3.25" width="7" height="7" rx="1.5"/><rect x="3.25" y="13.75" width="7" height="7" rx="1.5"/><rect x="13.75" y="13.75" width="7" height="7" rx="1.5"/>';
const CUBE = '<path d="m12 2.75 8 4.5v9.5l-8 4.5-8-4.5v-9.5l8-4.5Z"/><path d="m4.25 7.4 7.75 4.35 7.75-4.35M12 11.75v9.25"/>';

// Product marks, drawn simply in the product's colour.
const WHALE = '<g stroke="none" fill="#2396ed"><path d="M5.5 9.75h2.4v2.3H5.5zM8.3 9.75h2.4v2.3H8.3zM11.1 9.75h2.4v2.3h-2.4zM8.3 7.05h2.4v2.3H8.3zM11.1 7.05h2.4v2.3h-2.4zM11.1 4.35h2.4v2.3h-2.4zM13.9 9.75h2.4v2.3h-2.4z"/><path d="M2 12.6h15.8c.9 0 1.7-.3 2.2-.8-.7-1-.6-2.3.1-3.2.9.5 1.3 1.3 1.3 2.2.6-.1 1.2 0 1.6.2-.4 1-1.5 1.6-2.7 1.6C18.8 17 15.5 19.5 10 19.5c-4.8 0-7.8-2.3-8-6.9Z"/></g>';
const NODE = '<g stroke="none"><path fill="#4c9a3f" d="m12 2 8.7 5v10L12 22l-8.7-5V7L12 2Z"/><path fill="#6cc04a" d="m12 2 8.7 5L12 12 3.3 7 12 2Z"/><path fill="#3c873a" d="M12 12v10l8.7-5V7L12 12Z"/></g>';
const ELEPHANT = '<g stroke="none"><path fill="#336791" d="M7.3 2.7c-3.2.2-5 2.5-4.7 6 .3 3.3 1.5 7.3 3.1 8.2.9.5 1.7-.3 2.6-1.4.3 1 .8 1.3 1.7 1.3-.1 2.4.3 4.5 2.3 4.7 2.2.2 3-1.3 3-3.5v-1.6c2.9.5 5.4-.5 6-1.6-1 .2-1.9.1-2.5-.3 1.7-2.7 2.8-6.4 2.3-8.8-.5-2.3-3-3.3-5.7-2.8-1.2-.5-5.9-.6-8.1-.2Z"/><path fill="none" stroke="#fff" stroke-width="1" stroke-linecap="round" d="M8.3 15.5c-.5-2.5.5-3.5.2-6.5M15.3 16.4c-.3-2.4 1.8-4.4 1-8"/><circle cx="9.8" cy="8" r=".8" fill="#fff"/><circle cx="15" cy="7.6" r=".8" fill="#fff"/></g>';
const LEAF = '<g stroke="none"><path fill="#4faa41" d="M12 1.75c3.3 3.7 5 6.8 5 10.1 0 3.3-1.7 6-4.5 7.9l-.5 2.5-.5-2.5C8.7 17.85 7 15.15 7 11.85c0-3.3 1.7-6.4 5-10.1Z"/><path fill="#3a8a34" d="M12 1.75c3.3 3.7 5 6.8 5 10.1 0 3.3-1.7 6-4.5 7.9l-.5 2.5V1.75Z"/></g>';
const LAYERS = '<g stroke="none"><path fill="#a41e11" d="m2 15.8 10 4.7 10-4.7v-2.6H2v2.6Z"/><path fill="#d82c20" d="m2 13.2 10 4.6 10-4.6-10-4.5-10 4.5Z"/><path fill="#a41e11" d="m2 10.7 10 4.7 10-4.7V8.1H2v2.6Z"/><path fill="#d82c20" d="M2 8.1l10 4.7 10-4.7L12 3.5 2 8.1Z"/><path fill="#fff" d="m8 7.9 3.6-1.5 1 1.8L8 7.9Zm5.7.8 3-1.1-1.1 1.9-1.9-.8Z"/></g>';
const SNAKES = '<g stroke="none"><path fill="#3776ab" d="M11.9 2c-3.7 0-4.7 1.2-4.7 3v2.3h5v.8H5C3.1 8.1 2 9.7 2 12s1.1 4 2.9 4h1.7v-2.5c0-1.7 1.4-3 3.1-3h4.8c1.4 0 2.4-1.1 2.4-2.5V5c0-1.8-1.7-3-5-3ZM9.3 3.7a1 1 0 1 1 0 2 1 1 0 0 1 0-2Z"/><path fill="#ffd43b" d="M12.1 22c3.7 0 4.7-1.2 4.7-3v-2.3h-5v-.8H19c1.9 0 3-1.6 3-3.9s-1.1-4-2.9-4h-1.7v2.5c0 1.7-1.4 3-3.1 3H9.5A2.5 2.5 0 0 0 7.1 16v3c0 1.8 1.7 3 5 3Zm2.6-1.7a1 1 0 1 1 0-2 1 1 0 0 1 0 2Z"/></g>';
const GEAR_R = '<g stroke="none"><path fill="#ce422b" fill-rule="evenodd" d="m12 1.5 1.3 1.6 1.9-.9.7 2 2.1-.3v2.1l2.1.3-.5 2 1.9.9-1.1 1.8 1.4 1.5-1.6 1.3.8 1.9-2 .7.2 2.1H17l-.5 2-2-.4-1 1.9-1.8-1.1-1.6 1.4-1.2-1.7-1.9.7-.6-2-2.1.1.1-2.1-2-.6.6-2-1.8-1.1 1.2-1.7L1 10.5l1.7-1.2-.6-2 2-.5.1-2.1 2.1.2.7-2 1.9.8L12 1.5Zm0 3.7a6.8 6.8 0 1 0 0 13.6 6.8 6.8 0 0 0 0-13.6Z"/><path fill="#ce422b" d="M8 8h5.3c1.7 0 2.7.9 2.7 2.3 0 1-.5 1.7-1.4 2l1.7 3.2h-2.5l-1.4-2.9h-2v2.9H8V8Zm2.4 1.7v1.4h2.3c.6 0 .9-.2.9-.7s-.3-.7-.9-.7h-2.3Z"/></g>';
const PHP = '<ellipse cx="12" cy="12" rx="10.5" ry="6" fill="#777bb3" stroke="none"/><text x="12" y="14.4" text-anchor="middle" font-size="7" font-weight="700" font-style="italic" font-family="Arial, sans-serif" fill="#fff" stroke="none">php</text>';
const WORDPRESS = '<g stroke="none"><circle cx="12" cy="12" r="10" fill="#21759b"/><circle cx="12" cy="12" r="8.6" fill="none" stroke="#fff" stroke-width=".8"/><path fill="none" stroke="#fff" stroke-width="1.7" stroke-linejoin="round" d="m5.8 8.5 3.1 8.7 3-8.7 3.1 8.7 2.9-8.4M4.9 8.5h4.3M10.4 8.5h4.2"/></g>';

export const ICONS = {
    // Menu groups and the panel itself
    grid: '<rect x="3.5" y="3.5" width="6.75" height="6.75" rx="1.25"/><rect x="13.75" y="3.5" width="6.75" height="6.75" rx="1.25"/><rect x="3.5" y="13.75" width="6.75" height="6.75" rx="1.25"/><rect x="13.75" y="13.75" width="6.75" height="6.75" rx="1.25"/>',
    globe: GLOBE,
    folder: FOLDER,
    database: DB,
    mail: MAIL,
    code: '<path d="m7.5 7.5-4.75 4.5 4.75 4.5M16.5 7.5l4.75 4.5-4.75 4.5M13.75 4.75l-3.5 14.5"/>',
    box: CUBE,
    pulse: '<path d="M2.75 12H7l3-8 4.25 16 3-8h4"/>',
    shield: `${SHIELD}<path d="m8.75 11.75 2.25 2.25 4.25-4.5"/>`,
    sparkle: '<path d="M11 4.5c.7 4.3 2.2 5.8 6.5 6.5-4.3.7-5.8 2.2-6.5 6.5-.7-4.3-2.2-5.8-6.5-6.5 4.3-.7 5.8-2.2 6.5-6.5ZM18.5 3v4M16.5 5h4M18.5 17v3.5M16.75 18.75h3.5"/>',
    wrench: '<path d="M14.5 6.5a4.5 4.5 0 0 1 5.9-1.6l-2.9 2.9.4 2.3 2.3.4 1-1a4.5 4.5 0 0 1-6.3 4.4l-6.7 6.7a1.9 1.9 0 0 1-2.7-2.7l6.7-6.7a4.5 4.5 0 0 1 2.3-4.7Z"/>',
    users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 19.5c.4-3.7 3-5.5 6.5-5.5s6.1 1.8 6.5 5.5M15.5 4.8a3.5 3.5 0 0 1 0 6.4M18 14.5c2 .8 3.2 2.5 3.5 5"/>',
    sliders: '<path d="M3 6.5h10M17.5 6.5H21M3 12h3.5M11 12h10M3 17.5h8M15.5 17.5H21"/><circle cx="15.25" cy="6.5" r="2"/><circle cx="8.75" cy="12" r="2"/><circle cx="13.25" cy="17.5" r="2"/>',
    bolt: '<path d="M13.25 2.75 4.5 13.5h6.25l-1 7.75L18.5 10.5h-6.25l1-7.75Z"/>',
    chip: '<rect x="6" y="6" width="12" height="12" rx="2"/><rect x="9.5" y="9.5" width="5" height="5" rx=".75"/><path d="M9 3v3M15 3v3M9 18v3M15 18v3M3 9h3M3 15h3M18 9h3M18 15h3"/>',
    inbox: '<path d="M3 13.5 5.75 5.5h12.5L21 13.5v5H3v-5Z"/><path d="M3 13.5h5.25c.3 1.7 1.7 2.75 3.75 2.75s3.45-1.05 3.75-2.75H21"/>',
    disk: '<path d="M3 13.5 6 5h12l3 8.5v5.5H3v-5.5Z"/><path d="M3 13.5h18M7 16.3h.01M10 16.3h.01"/>',
    rocket: '<path d="M9 15c-.5-4.5 3-10.5 11-11-.5 8-6.5 11.5-11 11ZM9 15l-3.5-3.5 3-3.5M9 15l3.5 3.5 3.5-3M5.5 16c-1.5.5-2 3-2 4.5 1.5 0 4-.5 4.5-2"/><circle cx="14.75" cy="9.25" r="1.5"/>',
    wordpress: WORDPRESS, node: NODE, docker: WHALE, postgres: ELEPHANT, redis: LAYERS,

    // Domains
    'websites.list': `${WINDOW}<path class="a" d="M6.5 12h2M11 12h6.5M6.5 15.75h2M11 15.75h6.5"/>`,
    'websites.create': WINDOW + PLUS,
    'dns.zones': `${GLOBE}<path class="b" d="m13.5 13.5 8 2.9-3.5 1.6-1.6 3.5-2.9-8Z"/>`,
    'dns.nameservers': `${SERVER}<path class="a" d="M6.25 7.4h.01M9 7.4h5M6.25 16.6h.01M9 16.6h5"/>`,
    'dns.transfers': '<rect x="2.75" y="4" width="6" height="16" rx="1.5"/><rect x="15.25" y="4" width="6" height="16" rx="1.5"/><path d="M5.75 16.5h.01M18.25 16.5h.01"/><path class="a" d="M7 9.75h9.5m-2.25-2.25 2.25 2.25L14.25 12"/>',
    'rules.redirects.index': '<path d="M3.5 8h16m-4-4 4 4-4 4"/><path class="a" d="M20.5 16h-16m4-4-4 4 4 4"/>',

    // Files
    'ftp.index': `${FOLDER}<path d="M6.5 11.5h.01M9.5 11.5h8M6.5 15h.01M9.5 15h8"/>`,
    'ftp.create': FOLDER + PLUS,
    'ftp.connect': '<path d="M7 17.5a4.5 4.5 0 0 1-.6-8.95 6 6 0 0 1 11.5 1.2 3.9 3.9 0 0 1-.4 7.75"/><path class="a" d="M10 20.5v-7m-2 2 2-2 2 2M14.5 13.5v7m-2-2 2 2 2-2"/>',
    'backups.index': '<path d="M3.5 12a8.5 8.5 0 1 0 2.7-6.2L3.5 8.25M3.5 3.75v4.5H8"/><path class="a" d="M12 7.5V12l3 2"/>',
    'monitoring.index': '<rect x="2.75" y="4" width="18.5" height="12.5" rx="2"/><path d="M8.5 20.25h7M12 16.5v3.75"/><path class="a" d="M6 10.5h2.75l1.75-3 2.5 5.25 1.5-2.25H18"/>',
    'trash-backups.index': '<path d="M4 6.5h16M9 6.5V4.25h6V6.5M5.75 6.5l.9 14.25h10.7l.9-14.25M10 10.5v6M14 10.5v6"/>',
    'web-trash.index': `${WINDOW}<path class="b" d="M14.25 14.25h7.5l-.6 7h-6.3l-.6-7Z"/><path class="a" d="M13.5 13.9h9M16.7 13.5v-1h2.6v1"/>`,
    'migrations.index': '<path d="M14 3.75h4.5a2 2 0 0 1 2 2v12.5a2 2 0 0 1-2 2H14"/><path stroke="#f26b2b" d="M3 12h11.5m-4-4.25L14.75 12l-4.25 4.25"/>',
    'standby.index': `${SERVER}<path d="M6.25 7.4h.01M6.25 16.6h.01M9 7.4h4"/>${CHECK}`,

    // Databases
    'databases.list': DB,
    'databases.create': DB + PLUS,
    'databases.remote-access': DB + RIGHT,
    'databases.postgresql': ELEPHANT,
    'databases.mongodb': LEAF,
    'self-connection.manager': LAYERS,

    // Email
    'emails.list': MAIL,
    'emails.create': MAIL + PLUS,
    'emails.forwarders': MAIL + RIGHT,
    'emails.guide': MAIL + CHECK,
    'emails.smtp-relay': '<rect x="2" y="6" width="14" height="11.5" rx="2"/><path d="m2.75 7.75 6.25 4.5 6.25-4.5"/><path class="a" d="M18.5 9h3.5m-1.5-1.5L22 9l-1.5 1.5M18.5 14.5h3.5M20.5 13l1.5 1.5-1.5 1.5"/>',
    'emails.system-mail': MAIL + CLOCK,
    'emails.mail-ssl': MAIL + LOCK,
    'mail-health.index': `<rect x="2.75" y="4.75" width="18.5" height="14.5" rx="2.25"/>${PULSE}`,

    // Software
    'wordpress.index': WORDPRESS,
    'php.manager': PHP,
    'php.workers': '<rect x="3.5" y="3.5" width="17" height="4.75" rx="1.25"/><rect x="3.5" y="9.65" width="17" height="4.75" rx="1.25"/><rect x="3.5" y="15.8" width="17" height="4.75" rx="1.25"/><path class="a" d="M6.5 5.9h6M6.5 12h6M6.5 18.2h6"/>',
    'apps.node.index': NODE,
    'apps.python.index': SNAKES,
    'apps.rust.index': GEAR_R,
    'github.index': '<path stroke="none" fill="currentColor" d="M12 1.75A10.25 10.25 0 0 0 8.76 21.73c.5.1.7-.22.7-.49v-1.72c-2.85.62-3.45-1.37-3.45-1.37-.47-1.19-1.14-1.5-1.14-1.5-.93-.64.07-.63.07-.63 1.03.07 1.57 1.06 1.57 1.06.91 1.57 2.4 1.11 2.98.85.09-.66.36-1.11.65-1.37-2.28-.26-4.67-1.14-4.67-5.07 0-1.12.4-2.04 1.06-2.75-.11-.26-.46-1.3.1-2.72 0 0 .86-.28 2.82 1.05a9.8 9.8 0 0 1 5.13 0c1.96-1.33 2.82-1.05 2.82-1.05.56 1.42.21 2.46.1 2.72.66.71 1.06 1.63 1.06 2.75 0 3.94-2.4 4.81-4.68 5.06.37.32.7.94.7 1.9v2.81c0 .27.18.59.7.49A10.25 10.25 0 0 0 12 1.75Z"/>',
    'system.extensions.index': `${GRID}<path class="a" d="M17.25 3.5v7M13.75 7h7"/>`,

    // Docker
    'docker.overview': WHALE,
    'docker.containers': CUBE,
    'docker.stacks': '<path class="a" d="m12 3 9 4.5-9 4.5-9-4.5L12 3Z"/><path d="m3 12 9 4.5 9-4.5M3 16.5 12 21l9-4.5"/>',
    'docker.templates': `${GRID}<rect class="b" x="13.75" y="3.25" width="7" height="7" rx="1.5"/>`,
    'docker.images': '<rect x="3" y="4" width="18" height="16" rx="2.25"/><circle class="a" cx="8.5" cy="9" r="1.75"/><path d="m3.5 17.5 5-4.5 3.5 3 3.5-4 5 5"/>',
    'docker.networks': '<circle class="a" cx="12" cy="5" r="2.5"/><circle cx="5" cy="18.5" r="2.5"/><circle cx="19" cy="18.5" r="2.5"/><path d="m10.8 7.2-4.6 9M13.2 7.2l4.6 9M7.5 18.5h9"/>',
    'docker.volumes': `${DB}<path class="a" d="M7.5 15.4h.01"/>`,

    // Metrics
    'usage.index': '<path d="M4.2 18.5a9 9 0 1 1 15.6 0H4.2Z"/><path class="a" d="m12 14.5 4-4.5"/>',
    'bandwidth.index': `<rect x="2.75" y="4" width="18.5" height="16" rx="2.5"/><path class="a" d="M6 12.75h2.75l1.75-4 2.75 6.5 1.5-2.5H18"/>`,
    'tools.load-test.index': '<path d="M3 20.5h18M5.5 20.5v-5h3v5M10.5 20.5V11h3v9.5M15.5 20.5V7h3v13.5"/><path class="a" d="m4 10 5-4 3 1.5L17.5 3m-3 0h3v3"/>',

    // Security
    'security.manager': `${TERMINAL}<path class="b" d="M18 12.75 14.25 14.1v2.8c0 2.3 1.5 3.9 3.75 4.85 2.25-.95 3.75-2.55 3.75-4.85v-2.8L18 12.75Z"/><path class="w" d="m16.4 17 1.2 1.2 2.1-2.3"/>`,
    'security.firewall.rules': '<rect x="3" y="4" width="18" height="16" rx="1.75"/><path d="M3 9.3h18M3 14.7h18M9 4v5.3M15 9.3v5.4M9 14.7V20"/><path class="b" stroke="none" d="M9.75 10.1h4.5v3.8h-4.5zM15.75 15.5h4.5v3.7h-4.5z"/>',
    'rules.site-protection.index': '<rect x="4.5" y="10" width="15" height="11" rx="2.25"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/><path class="a" d="M12 14.25v2.5"/>',
    'security.center': `${SHIELD}<path class="a" d="m8.75 11.75 2.25 2.25 4.25-4.5"/>`,
    'security.center.findings': '<path d="M12 3.5 2.75 19.75h18.5L12 3.5Z"/><path class="a" d="M12 9.75v4.5M12 17h.01"/>',
    'security.center.scans': '<path d="M3.5 8V5.5a2 2 0 0 1 2-2H8M16 3.5h2.5a2 2 0 0 1 2 2V8M20.5 16v2.5a2 2 0 0 1-2 2H16M8 20.5H5.5a2 2 0 0 1-2-2V16"/><circle cx="12" cy="12" r="4.5"/><path class="a" d="M12 9.75V12l1.5 1"/>',
    'security.center.rules': '<rect x="3" y="4" width="18" height="16" rx="2.25"/><path d="M12.5 9h5.5M12.5 15h5.5"/><path class="a" d="m6 9 1.3 1.3L9.8 7.7M6 15l1.3 1.3 2.5-2.6"/>',
    'security.fail2ban': TERMINAL + CLOCK,
    'security.fail2ban.whitelist': LIST + CHECK,
    'security.fail2ban.blocklist': LIST + STOP,
    'security.login-audit': `<path d="M8.5 4.5H6a1.75 1.75 0 0 0-1.75 1.75v12.5c0 .97.78 1.75 1.75 1.75h12c.97 0 1.75-.78 1.75-1.75V6.25c0-.97-.78-1.75-1.75-1.75h-2.5"/><rect x="8.5" y="2.75" width="7" height="3.5" rx="1"/><path d="M8 11h7M8 14.75h3.5"/>${CHECK}`,
    'security.login-users': `${USER}<circle class="b" stroke="none" cx="18" cy="6" r="2.25"/>`,

    // Advanced
    'system.ip-addresses.index': '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 9.5v5M9.5 14.5v-5h1.75a1.6 1.6 0 0 1 0 3.2H9.5"/><path class="a" d="M16 12h.01M18.5 12h.01"/>',
    'php.xsendfile': '<path d="M13 3.5H6.5a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2H11M13 3.5 18.5 9v2.5M13 3.5V9h5.5"/><path class="a" d="M13.5 17.5h7.5m-3-3 3 3-3 3"/>',
    'rules.port-shares.index': '<circle class="a" cx="6" cy="12" r="2.75"/><circle cx="18" cy="5.75" r="2.75"/><circle cx="18" cy="18.25" r="2.75"/><path d="m8.5 10.7 7-3.65M8.5 13.3l7 3.65"/>',
    'tools.hash-forge.index': '<path class="a" d="M9.5 3.5 7.5 20.5M16.5 3.5l-2 17"/><path d="M4 9h17M3 15h17"/>',
    'seo.sitemap-verify.index': '<rect class="a" x="9" y="3" width="6" height="5" rx="1"/><rect x="2.5" y="16" width="6" height="5" rx="1"/><rect x="15.5" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M5.5 16v-4h13v4"/>',
    'seo.url-inspection.index': '<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/><path class="a" d="M10.5 7.5v6M7.5 10.5h6"/>',
    'seo.icon-generator.index': '<rect x="3" y="3" width="18" height="18" rx="3.5"/><path class="b" d="m12 7 1.5 3.2 3.5.45-2.55 2.45.65 3.45L12 14.85 8.9 16.55l.65-3.45L7 10.65l3.5-.45L12 7Z"/>',
    'seo.image-watermark.index': '<rect x="3" y="4" width="18" height="16" rx="2.25"/><path d="m3.5 17.5 5-4.5 3.5 3 3.5-4 5 5"/><path class="a" d="M8.5 7c1 1.2 1.6 1.9 1.6 2.7a1.6 1.6 0 0 1-3.2 0C6.9 8.9 7.5 8.2 8.5 7Z"/>',

    // Users and billing
    'users.manage': '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 19.5c.4-3.7 3-5.5 6.5-5.5s6.1 1.8 6.5 5.5"/><path class="a" d="M15.5 4.8a3.5 3.5 0 0 1 0 6.4M18 14.5c2 .8 3.2 2.5 3.5 5"/>',
    'admin.panel': USER + CHECK,
    'reseller.panel': USER + CLOCK,
    'user.panel': '<circle cx="12" cy="7.5" r="3.75"/><path d="M5 20c.5-4 3.3-6 7-6s6.5 2 7 6"/>',
    'shares.index': USER + PLUS,
    'billing.index': '<path d="M5 3.5h14v17l-2.3-1.5-2.35 1.5L12 19l-2.35 1.5L7.3 19 5 20.5v-17Z"/><path class="a" d="M8.5 8.5h7M8.5 12h4"/>',
    'billing.whmcs': '<rect x="2.75" y="5" width="18.5" height="14" rx="2.25"/><path d="M2.75 9.5h18.5"/><path class="a" d="M6 15h4"/>',

    // Preferences
    'settings.branding': '<rect x="3" y="6.5" width="18" height="14" rx="2"/><path d="M8.5 6.5v-3h7v3"/><path class="a" d="M8.5 13.5h7"/>',
    'settings.appearance': '<circle cx="12" cy="12" r="9"/><path class="b" d="M12 3a9 9 0 0 1 0 18V3Z"/>',
    'system.updates.index': '<path d="M20 11a8 8 0 0 0-14.5-3.5L4 9.5M4 4.5v5h5"/><path class="a" d="M4 13a8 8 0 0 0 14.5 3.5l1.5-2M20 19.5v-5h-5"/>',

    // AI
    'ai-gateway.dashboard': `${GRID}<path class="b" d="M17.25 2.75c.4 2.7 1.3 3.6 4 4-2.7.4-3.6 1.3-4 4-.4-2.7-1.3-3.6-4-4 2.7-.4 3.6-1.3 4-4Z"/>`,
    'ai-gateway.chat': '<path d="M4.5 4.5h15a1.75 1.75 0 0 1 1.75 1.75v9a1.75 1.75 0 0 1-1.75 1.75H10l-4.5 3.75V17h-1a1.75 1.75 0 0 1-1.75-1.75v-9A1.75 1.75 0 0 1 4.5 4.5Z"/><path class="b" d="M12 7c.45 2.7 1.05 3.3 3.75 3.75-2.7.45-3.3 1.05-3.75 3.75-.45-2.7-1.05-3.3-3.75-3.75C10.95 10.3 11.55 9.7 12 7Z"/>',
    'ai-gateway.providers.index': '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 3v3M15 3v3M9 18v3M15 18v3M3 9h3M3 15h3M18 9h3M18 15h3"/><rect class="b" x="9.5" y="9.5" width="5" height="5" rx="1"/>',
    'ai-gateway.voice.index': '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11.5a6.5 6.5 0 0 0 13 0M12 18v3M9 21h6"/><path class="a" d="M2.5 9v4M21.5 9v4"/>',
    'ai-gateway.local.index': '<rect x="2.75" y="4" width="18.5" height="12.5" rx="2"/><path d="M8.5 20.25h7M12 16.5v3.75"/><path class="b" d="M12 6.75c.4 2.5 1 3.1 3.5 3.5-2.5.4-3.1 1-3.5 3.5-.4-2.5-1-3.1-3.5-3.5 2.5-.4 3.1-1 3.5-3.5Z"/>',
    'ai-gateway.api-keys.index': '<circle cx="7" cy="12" r="4"/><path d="M11 12h10v3.5M17 12v2.75"/><path class="a" d="M7 12h.01"/>',
    'ai-gateway.docs': '<path d="M13.5 3h-7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h11a2 2 0 0 0 2-2V9l-6-6ZM13.5 3v6h6"/><path class="a" d="m10 12-2 2.25 2 2.25M14 12l2 2.25-2 2.25"/>',
    'mcp.tokens.index': '<circle cx="5" cy="12" r="2.5"/><circle class="b" cx="18.5" cy="6" r="2.5"/><circle class="b" cx="18.5" cy="18" r="2.5"/><path d="M7.5 12H12m4.5-5.2L12 12l4.5 5.2"/>',
};
