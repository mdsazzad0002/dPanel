// What a new account gets until the admin changes it; 0 is "no limit" from bandwidth on.
export const defaultQuota = () => ({
    max_storage_mb: 1024, max_mailboxes: 5, max_websites: 1, max_databases: 1, max_bandwidth_gb: 10,
    max_emails_per_hour: 0, max_emails_per_day: 0, max_cpu_percent: 0, max_memory_mb: 0, max_processes: 0,
    enforcement_mode: 'report', over_bandwidth_action: 'notify', allow_forwarding: true, allow_aliases: false,
});
