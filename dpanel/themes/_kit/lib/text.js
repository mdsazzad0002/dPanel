import { useI18n } from 'vue-i18n';

// Words of the kit that the panel's own translations do not have.
const KEYS = ['overview', 'domains', 'email', 'databases', 'files', 'software', 'docker', 'security', 'seo', 'ai', 'users', 'system', 'allMenu', 'filter', 'findTool', 'nothing', 'tool', 'group', 'about', 'allTools', 'open', 'more', 'less', 'needsAttention', 'twoFactor', 'serviceDown', 'nearlyFull', 'usage', 'addWebsite'];
const WORDS = {
    en: ['Overview', 'Domains', 'Email', 'Databases', 'Files', 'Software', 'Docker', 'Security', 'Traffic & SEO', 'AI Gateway', 'Users & Billing', 'System', 'All menus', 'Filter the menu…', 'Find a tool…', 'No tool matches “{query}”.', 'Tool', 'Group', 'What it does', 'All tools', 'Open', '{count} more', 'Show less', 'Needs your attention', 'Two-factor login is off for your account.', '{name} is not running.', '{name}: {percent}% used.', 'Usage', 'Add website'],
    bn: ['ওভারভিউ', 'ডোমেইন', 'ইমেইল', 'ডাটাবেস', 'ফাইল', 'সফটওয়্যার', 'Docker', 'নিরাপত্তা', 'ট্রাফিক ও SEO', 'AI গেটওয়ে', 'ইউজার ও বিলিং', 'সিস্টেম', 'সব মেনু', 'মেনু খুঁজুন…', 'টুল খুঁজুন…', '“{query}” নামে কোনো টুল নেই।', 'টুল', 'গ্রুপ', 'কাজ', 'সব টুল', 'খুলুন', 'আরও {count}টি', 'কম দেখান', 'দেখা দরকার', 'আপনার অ্যাকাউন্টে টু-ফ্যাক্টর লগইন বন্ধ।', '{name} চলছে না।', '{name}: {percent}% ব্যবহৃত।', 'ব্যবহার', 'ওয়েবসাইট যোগ করুন'],
    hi: ['ओवरव्यू', 'डोमेन', 'ईमेल', 'डेटाबेस', 'फ़ाइलें', 'सॉफ़्टवेयर', 'Docker', 'सुरक्षा', 'ट्रैफ़िक और SEO', 'AI गेटवे', 'यूज़र और बिलिंग', 'सिस्टम', 'सभी मेन्यू', 'मेन्यू में खोजें…', 'टूल खोजें…', '“{query}” से कोई टूल नहीं मिला।', 'टूल', 'ग्रुप', 'काम', 'सभी टूल', 'खोलें', '{count} और', 'कम दिखाएँ', 'ध्यान दें', 'आपके खाते में टू-फ़ैक्टर लॉगिन बंद है।', '{name} नहीं चल रहा।', '{name}: {percent}% इस्तेमाल।', 'इस्तेमाल', 'वेबसाइट जोड़ें'],
    ar: ['نظرة عامة', 'النطاقات', 'البريد', 'قواعد البيانات', 'الملفات', 'البرمجيات', 'Docker', 'الأمان', 'الزيارات وSEO', 'بوابة الذكاء الاصطناعي', 'المستخدمون والفوترة', 'النظام', 'كل القوائم', 'ابحث في القائمة…', 'ابحث عن أداة…', 'لا توجد أداة تطابق “{query}”.', 'الأداة', 'المجموعة', 'الوظيفة', 'كل الأدوات', 'فتح', '{count} أخرى', 'عرض أقل', 'يحتاج انتباهك', 'المصادقة الثنائية متوقفة في حسابك.', '{name} لا يعمل.', '{name}: استُخدم {percent}%.', 'الاستخدام', 'أضف موقعًا'],
    zh: ['概览', '域名', '邮箱', '数据库', '文件', '软件', 'Docker', '安全', '流量与 SEO', 'AI 网关', '用户与计费', '系统', '全部菜单', '筛选菜单…', '查找工具…', '没有与“{query}”匹配的工具。', '工具', '分组', '用途', '全部工具', '打开', '还有 {count} 个', '收起', '需要处理', '您的账户未开启双重验证。', '{name} 未运行。', '{name}：已使用 {percent}%。', '用量', '添加网站'],
};

export function useText() {
    const { locale } = useI18n();

    return (key, values = {}) => {
        const index = KEYS.indexOf(key);
        const line = WORDS[locale.value]?.[index] ?? WORDS.en[index] ?? key;

        return Object.entries(values).reduce((text, [name, value]) => text.replace(`{${name}}`, value), line);
    };
}
