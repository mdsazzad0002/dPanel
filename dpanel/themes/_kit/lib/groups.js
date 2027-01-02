/**
 * Which panel page is in which group, and in what order, for themes that use `useDesk()`.
 * Move a route name to another list to move the page in the menu and the dashboard of those themes.
 * A page that is in no list lands in "system". `tone` is the colour of the group's icon.
 */
export const SECTIONS = [
    { id: 'overview', links: ['usage.index', 'bandwidth.index', 'monitoring.index'] },
    {
        id: 'hosting',
        groups: [
            { id: 'domains', icon: 'bi-globe2', tone: 'blue', routes: ['websites.list', 'websites.create', 'dns.zones', 'rules.redirects.index', 'dns.nameservers', 'dns.transfers', 'shares.index'] },
            { id: 'email', icon: 'bi-envelope', tone: 'amber', routes: ['emails.list', 'emails.create', 'emails.forwarders', 'emails.guide', 'mail-health.index', 'emails.smtp-relay', 'emails.system-mail', 'emails.mail-ssl'] },
            { id: 'databases', icon: 'bi-database', tone: 'cyan', routes: ['databases.list', 'databases.create', 'databases.remote-access', 'databases.postgresql', 'databases.mongodb', 'self-connection.manager'] },
            { id: 'files', icon: 'bi-folder2', tone: 'green', routes: ['ftp.index', 'ftp.create', 'ftp.connect', 'backups.index', 'trash-backups.index', 'web-trash.index', 'migrations.index', 'standby.index'] },
        ],
    },
    {
        id: 'advanced',
        groups: [
            { id: 'software', icon: 'bi-box', tone: 'violet', routes: ['wordpress.index', 'php.manager', 'php.workers', 'php.xsendfile', 'apps.node.index', 'apps.python.index', 'apps.rust.index', 'github.index', 'system.extensions.index'] },
            { id: 'docker', icon: 'bi-boxes', tone: 'cyan', routes: ['docker.overview', 'docker.containers', 'docker.stacks', 'docker.templates', 'docker.images', 'docker.networks', 'docker.volumes'] },
            { id: 'security', icon: 'bi-shield-check', tone: 'red', routes: ['security.manager', 'security.firewall.rules', 'rules.site-protection.index', 'security.center', 'security.center.findings', 'security.center.scans', 'security.center.rules', 'security.fail2ban', 'security.fail2ban.whitelist', 'security.fail2ban.blocklist', 'security.login-audit', 'security.login-users'] },
            { id: 'seo', icon: 'bi-graph-up', tone: 'green', routes: ['seo.sitemap-verify.index', 'seo.url-inspection.index', 'seo.icon-generator.index', 'seo.image-watermark.index', 'rules.port-shares.index', 'tools.load-test.index'] },
            { id: 'ai', icon: 'bi-stars', tone: 'violet', routes: ['ai-gateway.dashboard', 'ai-gateway.chat', 'ai-gateway.providers.index', 'ai-gateway.voice.index', 'ai-gateway.local.index', 'ai-gateway.api-keys.index', 'ai-gateway.docs', 'mcp.tokens.index'] },
        ],
    },
    {
        id: 'admin',
        groups: [
            { id: 'users', icon: 'bi-people', tone: 'amber', routes: ['users.manage', 'admin.panel', 'reseller.panel', 'user.panel', 'billing.index', 'billing.whmcs'] },
            { id: 'system', icon: 'bi-gear', tone: 'blue', routes: ['settings.appearance', 'settings.branding', 'system.ip-addresses.index', 'system.updates.index', 'tools.hash-forge.index'] },
        ],
    },
];

/**
 * @param {object[]} menu `visibleMenu` of usePanelMenu(): only what this user may open
 * @param {(item: object) => string|null} routeOf
 * @returns {{ id: string, links: object[], groups: object[] }[]} without what is empty
 */
export function groupMenu(menu, routeOf) {
    const pages = new Map();
    for (const entry of menu) {
        for (const item of entry.children ?? [entry]) {
            const route = routeOf(item);
            if (route && route !== 'dashboard' && !pages.has(route)) pages.set(route, { ...item, route, hint: item.hint || entry.hint || '' });
        }
    }

    const take = (routes = []) => routes.filter((route) => pages.has(route)).map((route) => {
        const item = pages.get(route);
        pages.delete(route);

        return item;
    });
    const sections = SECTIONS.map(({ id, links, groups = [] }) => ({
        id,
        links: take(links),
        groups: groups.map((group) => ({ ...group, items: take(group.routes) })),
    }));
    sections.at(-1).groups.at(-1).items.push(...pages.values());

    return sections
        .map((section) => ({ ...section, groups: section.groups.filter((group) => group.items.length) }))
        .filter((section) => section.id === 'overview' || section.groups.length);
}
