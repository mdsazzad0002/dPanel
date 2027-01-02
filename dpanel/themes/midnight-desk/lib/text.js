import { useI18n } from 'vue-i18n';

// Words of this theme that the panel's own translations do not have.
const TEXT = {
    en: {
        overview: 'Overview', hosting: 'My hosting', advanced: 'Advanced', admin: 'Administration',
        domains: 'Domains', email: 'Email', databases: 'Databases', files: 'Files', software: 'Software', docker: 'Docker', security: 'Security', seo: 'Traffic & SEO', ai: 'AI Gateway', users: 'Users & Billing', system: 'System',
        roleAdmin: 'Admin', roleReseller: 'Reseller', roleUser: 'Hosting',
        ask: 'What do you want to do today?', task: 'Search a task: “backup”, “php”, “mailbox”…', jump: 'Jump to page…', nothing: 'No tool matches “{query}”.',
        wordpress: 'WordPress Manager', wordpressText: 'Install WordPress, keep it updated and manage every site in one place.',
        templates: 'App templates', templatesText: 'Ready-made apps in Docker: pick one and it runs in a moment.', browse: 'Browse apps', open: 'Open',
        attention: '{count} thing needs your attention', attentionMany: '{count} things need your attention', attentionText: 'Each line links to the page that fixes it.', allGood: 'Everything looks good', allGoodText: 'Nothing needs your attention now.',
        twoFactor: 'Two-factor login is off for your account.', serviceDown: '{name} is not running.', nearlyFull: '{name}: {percent}% used.',
        space: 'Your space', server: 'Server', addWebsite: 'Add website',
    },
    bn: {
        overview: 'ওভারভিউ', hosting: 'আমার হোস্টিং', advanced: 'অ্যাডভান্সড', admin: 'প্রশাসন',
        domains: 'ডোমেইন', email: 'ইমেইল', databases: 'ডাটাবেস', files: 'ফাইল', software: 'সফটওয়্যার', docker: 'Docker', security: 'নিরাপত্তা', seo: 'ট্রাফিক ও SEO', ai: 'AI গেটওয়ে', users: 'ইউজার ও বিলিং', system: 'সিস্টেম',
        roleAdmin: 'অ্যাডমিন', roleReseller: 'রিসেলার', roleUser: 'হোস্টিং',
        ask: 'আজ আপনি কী করতে চান?', task: 'কাজ খুঁজুন: “backup”, “php”, “mailbox”…', jump: 'পেজে যান…', nothing: '“{query}” নামে কোনো টুল নেই।',
        wordpress: 'WordPress ম্যানেজার', wordpressText: 'WordPress ইনস্টল করুন, আপডেট রাখুন, সব সাইট এক জায়গা থেকে চালান।',
        templates: 'অ্যাপ টেমপ্লেট', templatesText: 'Docker-এ তৈরি অ্যাপ: একটি বেছে নিন, মুহূর্তেই চালু হবে।', browse: 'অ্যাপ দেখুন', open: 'খুলুন',
        attention: '{count}টি বিষয় দেখা দরকার', attentionMany: '{count}টি বিষয় দেখা দরকার', attentionText: 'প্রতিটি লাইন থেকে সমাধানের পেজে যাওয়া যায়।', allGood: 'সব ঠিক আছে', allGoodText: 'এখন কিছু দেখার দরকার নেই।',
        twoFactor: 'আপনার অ্যাকাউন্টে টু-ফ্যাক্টর লগইন বন্ধ।', serviceDown: '{name} চলছে না।', nearlyFull: '{name}: {percent}% ব্যবহৃত।',
        space: 'আপনার স্পেস', server: 'সার্ভার', addWebsite: 'ওয়েবসাইট যোগ করুন',
    },
    hi: {
        overview: 'ओवरव्यू', hosting: 'मेरी होस्टिंग', advanced: 'एडवांस्ड', admin: 'प्रशासन',
        domains: 'डोमेन', email: 'ईमेल', databases: 'डेटाबेस', files: 'फ़ाइलें', software: 'सॉफ़्टवेयर', docker: 'Docker', security: 'सुरक्षा', seo: 'ट्रैफ़िक और SEO', ai: 'AI गेटवे', users: 'यूज़र और बिलिंग', system: 'सिस्टम',
        roleAdmin: 'एडमिन', roleReseller: 'रीसेलर', roleUser: 'होस्टिंग',
        ask: 'आज आप क्या करना चाहते हैं?', task: 'काम खोजें: “backup”, “php”, “mailbox”…', jump: 'पेज पर जाएँ…', nothing: '“{query}” से कोई टूल नहीं मिला।',
        wordpress: 'WordPress मैनेजर', wordpressText: 'WordPress इंस्टॉल करें, अपडेट रखें और सभी साइटें एक जगह से चलाएँ।',
        templates: 'ऐप टेम्पलेट', templatesText: 'Docker में तैयार ऐप: एक चुनें और वह तुरंत चलेगा।', browse: 'ऐप देखें', open: 'खोलें',
        attention: '{count} चीज़ पर ध्यान दें', attentionMany: '{count} चीज़ों पर ध्यान दें', attentionText: 'हर लाइन उसे ठीक करने वाले पेज पर ले जाती है।', allGood: 'सब ठीक है', allGoodText: 'अभी किसी चीज़ पर ध्यान देने की ज़रूरत नहीं।',
        twoFactor: 'आपके खाते में टू-फ़ैक्टर लॉगिन बंद है।', serviceDown: '{name} नहीं चल रहा।', nearlyFull: '{name}: {percent}% इस्तेमाल।',
        space: 'आपका स्पेस', server: 'सर्वर', addWebsite: 'वेबसाइट जोड़ें',
    },
    ar: {
        overview: 'نظرة عامة', hosting: 'استضافتي', advanced: 'متقدم', admin: 'الإدارة',
        domains: 'النطاقات', email: 'البريد', databases: 'قواعد البيانات', files: 'الملفات', software: 'البرمجيات', docker: 'Docker', security: 'الأمان', seo: 'الزيارات وSEO', ai: 'بوابة الذكاء الاصطناعي', users: 'المستخدمون والفوترة', system: 'النظام',
        roleAdmin: 'مدير', roleReseller: 'موزع', roleUser: 'استضافة',
        ask: 'ماذا تريد أن تفعل اليوم؟', task: 'ابحث عن مهمة: “backup”، “php”، “mailbox”…', jump: 'انتقل إلى صفحة…', nothing: 'لا توجد أداة تطابق “{query}”.',
        wordpress: 'مدير WordPress', wordpressText: 'ثبّت WordPress وحدّثه وأدر كل مواقعك من مكان واحد.',
        templates: 'قوالب التطبيقات', templatesText: 'تطبيقات جاهزة في Docker: اختر واحدًا ليعمل خلال لحظات.', browse: 'تصفح التطبيقات', open: 'فتح',
        attention: 'هناك {count} أمر يحتاج انتباهك', attentionMany: 'هناك {count} أمور تحتاج انتباهك', attentionText: 'كل سطر يقود إلى الصفحة التي تعالجه.', allGood: 'كل شيء على ما يرام', allGoodText: 'لا شيء يحتاج انتباهك الآن.',
        twoFactor: 'المصادقة الثنائية متوقفة في حسابك.', serviceDown: '{name} لا يعمل.', nearlyFull: '{name}: استُخدم {percent}%.',
        space: 'مساحتك', server: 'الخادم', addWebsite: 'أضف موقعًا',
    },
    zh: {
        overview: '概览', hosting: '我的托管', advanced: '高级', admin: '管理',
        domains: '域名', email: '邮箱', databases: '数据库', files: '文件', software: '软件', docker: 'Docker', security: '安全', seo: '流量与 SEO', ai: 'AI 网关', users: '用户与计费', system: '系统',
        roleAdmin: '管理员', roleReseller: '代理商', roleUser: '托管',
        ask: '今天想做什么？', task: '搜索任务：“backup”、“php”、“mailbox”…', jump: '跳转到页面…', nothing: '没有与“{query}”匹配的工具。',
        wordpress: 'WordPress 管理', wordpressText: '安装 WordPress、保持更新，并在一处管理所有站点。',
        templates: '应用模板', templatesText: 'Docker 中的现成应用：选一个即可运行。', browse: '浏览应用', open: '打开',
        attention: '有 {count} 件事需要处理', attentionMany: '有 {count} 件事需要处理', attentionText: '每一行都链接到处理它的页面。', allGood: '一切正常', allGoodText: '目前没有需要处理的事。',
        twoFactor: '您的账户未开启双重验证。', serviceDown: '{name} 未运行。', nearlyFull: '{name}：已使用 {percent}%。',
        space: '您的空间', server: '服务器', addWebsite: '添加网站',
    },
};

export function useText() {
    const { locale } = useI18n();

    return (key, values = {}) => Object.entries(values).reduce(
        (line, [name, value]) => line.replace(`{${name}}`, value),
        TEXT[locale.value]?.[key] ?? TEXT.en[key] ?? key,
    );
}
