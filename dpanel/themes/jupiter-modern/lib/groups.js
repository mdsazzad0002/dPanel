/**
 * The menu groups of this theme: which panel pages go where, in which order.
 * Move a route name to another list to move the page, in the sidebar and on the dashboard.
 * A panel page that is in no list (a new one, for example) lands in "advanced".
 */
export const SECTIONS = [
    {
        id: 'hosting',
        groups: [
            { id: 'domains', icon: 'globe', routes: ['websites.list', 'websites.create', 'dns.zones', 'dns.nameservers', 'dns.transfers', 'rules.redirects.index'] },
            { id: 'files', icon: 'folder', routes: ['ftp.index', 'ftp.create', 'ftp.connect', 'backups.index', 'trash-backups.index', 'web-trash.index', 'migrations.index', 'standby.index'] },
            { id: 'databases', icon: 'database', routes: ['databases.list', 'databases.create', 'databases.remote-access', 'databases.postgresql', 'databases.mongodb', 'self-connection.manager'] },
            { id: 'email', icon: 'mail', routes: ['emails.list', 'emails.create', 'emails.forwarders', 'emails.guide', 'emails.smtp-relay', 'emails.system-mail', 'emails.mail-ssl', 'mail-health.index'] },
        ],
    },
    {
        id: 'platform',
        groups: [
            { id: 'software', icon: 'code', routes: ['wordpress.index', 'php.manager', 'php.workers', 'apps.node.index', 'apps.python.index', 'apps.rust.index', 'github.index', 'system.extensions.index'] },
            { id: 'docker', icon: 'box', routes: ['docker.overview', 'docker.containers', 'docker.stacks', 'docker.templates', 'docker.images', 'docker.networks', 'docker.volumes'] },
            { id: 'metrics', icon: 'pulse', routes: ['usage.index', 'bandwidth.index', 'monitoring.index', 'tools.load-test.index'] },
            { id: 'security', icon: 'shield', routes: ['security.manager', 'security.firewall.rules', 'rules.site-protection.index', 'security.center', 'security.center.findings', 'security.center.scans', 'security.center.rules', 'security.fail2ban', 'security.fail2ban.whitelist', 'security.fail2ban.blocklist', 'security.login-audit', 'security.login-users'] },
            { id: 'ai', icon: 'sparkle', routes: ['ai-gateway.dashboard', 'ai-gateway.chat', 'ai-gateway.providers.index', 'ai-gateway.voice.index', 'ai-gateway.local.index', 'ai-gateway.api-keys.index', 'ai-gateway.docs', 'mcp.tokens.index'] },
        ],
    },
    {
        id: 'admin',
        groups: [
            { id: 'advanced', icon: 'wrench', routes: ['system.ip-addresses.index', 'php.xsendfile', 'rules.port-shares.index', 'tools.hash-forge.index', 'seo.sitemap-verify.index', 'seo.url-inspection.index', 'seo.icon-generator.index', 'seo.image-watermark.index'] },
            { id: 'users', icon: 'users', routes: ['users.manage', 'admin.panel', 'reseller.panel', 'user.panel', 'shares.index', 'billing.index', 'billing.whmcs'] },
            { id: 'preferences', icon: 'sliders', routes: ['settings.branding', 'settings.appearance', 'system.updates.index'] },
        ],
    },
];

// The dashboard shows the cards in this order.
export const DASHBOARD_ORDER = ['domains', 'files', 'databases', 'email', 'software', 'docker', 'metrics', 'security', 'advanced', 'users', 'preferences', 'ai'];

/**
 * @param {object[]} menu `visibleMenu` of usePanelMenu(): only what this user may open
 * @param {(item: object) => string|null} routeOf
 * @returns {{ id: string, groups: { id: string, icon: string, items: object[] }[] }[]} without empty groups
 */
export function groupMenu(menu, routeOf) {
    const pages = new Map();
    for (const entry of menu) {
        for (const item of entry.children ?? [entry]) {
            const route = routeOf(item);
            if (!route || route === 'dashboard' || pages.has(route)) continue;
            // "Not installed" is on the group (Docker), so its pages carry it too.
            pages.set(route, { ...item, route, hint: item.hint || entry.hint || '' });
        }
    }

    const take = (route) => {
        const item = pages.get(route);
        pages.delete(route);
        return item;
    };
    const sections = SECTIONS.map((section) => ({
        ...section,
        groups: section.groups.map((group) => ({ ...group, items: group.routes.map(take).filter(Boolean) })),
    }));
    sections.flatMap((section) => section.groups).find((group) => group.id === 'advanced').items.push(...pages.values());

    return sections
        .map((section) => ({ ...section, groups: section.groups.filter((group) => group.items.length) }))
        .filter((section) => section.groups.length);
}
