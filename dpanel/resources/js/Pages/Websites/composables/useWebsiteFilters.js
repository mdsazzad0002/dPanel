import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const mainTypes = ['primary', 'main'];
const subdomainTypes = ['subdomain', 'sub'];
const typeOf = (item) => String(item?.type ?? '').toLowerCase();

const matchers = {
    all: () => true,
    ssl: (item) => Boolean(item.enable_ssl),
    noSsl: (item) => !item.enable_ssl,
    main: (item) => mainTypes.includes(typeOf(item)),
    subdomains: (item) => subdomainTypes.includes(typeOf(item)),
};

/**
 * The quick filter chips over the website list; one is active at a time.
 * `sites` is a ref of the rows the list shows: websites with their own files,
 * without the aliases nested under them.
 */
export function useWebsiteFilters(sites) {
    const { t } = useI18n();
    const activeFilter = ref('all');

    const labels = {
        all: 'websites.list.all',
        ssl: 'websites.list.withSsl',
        noSsl: 'websites.list.withoutSsl',
        main: 'websites.list.mainDomains',
        subdomains: 'websites.list.subdomains',
    };

    const filterChips = computed(() => Object.keys(matchers).map((key) => ({
        key,
        label: t(labels[key]),
        count: sites.value.filter(matchers[key]).length,
    })));

    const matchesFilter = (item) => matchers[activeFilter.value](item);

    return { activeFilter, filterChips, matchesFilter };
}
