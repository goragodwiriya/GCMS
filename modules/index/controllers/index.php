<?php
/**
 * @filesource modules/index/controllers/index.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Index\Index;

use Kotchasan\Http\Request;
use Kotchasan\Http\Response;
use Kotchasan\Language;
use Kotchasan\Template;
use Kotchasan\Text;
use Web\Gcms;
use Web\Login;

/**
 * Controller for displaying web pages
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Controller extends \Web\Controller
{
    /**
     * Head tags that change from page to page — marked data-page-meta, the ones
     * PageNavigator (Now.js) replaces when a page loads without a reload
     */
    private const PAGE_META = ['robots', 'description', 'keywords', 'canonical',
        'og:type', 'og:title', 'og:description', 'og:url',
        'og:image', 'og:image:alt', 'og:image:width', 'og:image:height', 'og:image:type',
        'twitter:card', 'twitter:image', 'twitter:title', 'twitter:description', 'twitter:url'];

    /**
     * @var mixed
     */
    private $isAdmin;

    /**
     * Modules whose pages hold nothing but public content. Left out on purpose:
     * member forms, shop and payment, grades, courses, received documents.
     */
    private const PUBLIC_MODULES = ['Home', 'Index', 'Document', 'Board', 'Gallery', 'Video',
        'Portfolio', 'Event', 'Download', 'Personnel'];

    /**
     * A page of PUBLIC_MODULES read by somebody who is not logged in
     *
     * @var bool
     */
    private $publicPage = false;

    /**
     * Main website page (index.html)
     * Returns HTML
     *
     * @param Request $request
     */
    public function index(Request $request)
    {
        if (!defined('DATA_FOLDER')) {
            // Domain not found, show 404 page
            \Index\Usernotfound\Controller::execute();
            exit;
        }
        // Variable to prevent direct page access
        define('MAIN_INIT', 'indexhtml');
        // Verify login (supports both JWT Token and Session)
        Login::create($request);
        // Language being used
        Language::name();
        // website administrator
        $this->isAdmin = Login::isAdmin();
        // Set theme for template — แอดมินดูตัวอย่างธีมได้ด้วย ?theme_preview=<slug>
        // (ธีมใน themes/ หรือธีมตัวอย่างของ AI Theme Generator) โดยไม่เปลี่ยนธีมของเว็บ
        $preview = $this->isAdmin ? \Gcms\Theme::previewable($request->get('theme_preview')->filter('a-z0-9\-')) : null;
        Template::init($preview ?? self::$cfg->skin);
        $page = null;
        // public site is unavailable regardless of maintenance mode. Admins
        // can still preview the live site while logged in, same exception the
        // maintenance-mode check below already makes.
        if (!empty(self::$cfg->show_maintenance) && !$this->isAdmin) {
            Gcms::$view = new \Index\Maintenance\View();
        } elseif (!empty(self::$cfg->show_intro) && str_replace([BASE_PATH, '/'], '', $request->getUri()->getPath()) == '') {
            Gcms::$view = new \Index\Intro\View();
        } else {
            // View for GCMS
            Gcms::$view = new \Web\View();
            // Retrieve login information
            $login = Login::isMember();
            // Load menu
            Gcms::$menu = \Index\Menu\Controller::init($login);
            // โหลด Counter
            $new_day = \Index\Counter\Model::init($request);
            // Load installed modules and can be used and Cron
            Gcms::$module = \Index\Module\Controller::init(Gcms::$menu, $new_day);
            // Website information
            $img_logo = $this->setupSiteInfo();
            // home page (first menu item)
            $home = Gcms::$menu->getHomeMenu();
            if ($home) {
                $home->canonical = WEB_URL.'index.php';
                // breadcrumb หน้า home
                Gcms::$view->addBreadcrumb($home->canonical, $home->menu_text, $home->menu_tooltip, 'icon-home');
            }
            // Check the called module
            $modules = Gcms::$module->checkModuleCalled($request->getQueryParams());
            // Load all widgets
            Gcms::$widget = \Index\Widget\Controller::load();
            if (!empty($modules)) {
                $this->publicPage = !$login && $modules->className !== 'Index\Member\Controller'
                    && in_array(strtok($modules->className, '\\'), self::PUBLIC_MODULES, true);
                // Load the calling module
                $page = createClass($modules->className)->{$modules->method}($request, $modules->module);
            }
            if (empty($page)) {
                // The requested page (index) was not found.
                $page = \Index\Error\Controller::create()->init('index');
            }
            // Set Meta Tags
            $this->setupMetaTags($page);

            // Languages Menus
            $languages = Template::create('', '', 'language');
            foreach (self::$cfg->languages as $lng) {
                $languages->add([
                    '/{LNG}/' => $lng
                ]);
            }
            // content
            Gcms::$view->setContents([
                // Home page content
                '/{MAIN}/' => $page->detail,
                // logo
                '/{LOGO}/' => $img_logo,
                // Title
                '/{TITLE}/' => $page->topic,
                // Languages Menus
                '/{LANGUAGES}/' => $languages->render()
            ]);
        }
        // Export to HTML
        $this->sendResponse($page, $request);
    }

    /**
     * Set up website information (Organization JSON-LD + header logo)
     */
    private function setupSiteInfo()
    {
        $company = self::$cfg->company ?? [];

        // Build Organization schema — prefer BookStore for bookstore CMS
        Gcms::$site = [
            '@type' => !empty(self::$cfg->site_type) ? self::$cfg->site_type : 'Organization',
            'name' => \Kotchasan\Text::plainText(self::$cfg->web_title),
            'description' => \Kotchasan\Text::plainText(self::$cfg->web_description ?? ''),
            'url' => WEB_URL.'index.php'
        ];

        // Contact info from company config
        if (!empty($company['phone'])) {
            Gcms::$site['telephone'] = $company['phone'];
        }
        if (!empty($company['email'])) {
            Gcms::$site['email'] = $company['email'];
        }
        if (!empty($company['address'])) {
            Gcms::$site['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => $company['address'],
                'addressCountry' => 'TH'
            ];
        }

        // Social profiles (sameAs)
        $sameAs = [];
        $facebookUrl = Gcms::facebookPageUrl(self::$cfg);
        if ($facebookUrl !== '') {
            $sameAs[] = $facebookUrl;
        }
        if (!empty(self::$cfg->line_id)) {
            $sameAs[] = 'https://line.me/ti/p/'.self::$cfg->line_id;
        }
        if (!empty($sameAs)) {
            Gcms::$site['sameAs'] = $sameAs;
        }

        // Logo: priority order — header logo → company_logo → site_logo
        $img_logo = '<span>{WEBTITLE}</span>';

        $logoSources = [];
        if (!empty(self::$cfg->header['logo'])) {
            $logoSources[] = ['path' => ROOT_PATH.DATA_FOLDER.'image/'.self::$cfg->header['logo'],
                'url' => WEB_URL.DATA_FOLDER.'image/'.self::$cfg->header['logo'],
                'forHeader' => true];
        }
        // company_logo / site_logo อยู่ที่ datas/images/ ที่เดียวกับที่หน้าตั้งค่าบันทึก (เหมือน adminframework)
        foreach (['company_logo', 'site_logo'] as $item) {
            $file = self::siteImage($item);
            if ($file !== null) {
                $logoSources[] = ['path' => ROOT_PATH.DATA_FOLDER.$file,
                    'url' => WEB_URL.DATA_FOLDER.$file,
                    'forHeader' => false];
            }
        }

        foreach ($logoSources as $src) {
            if (!is_file($src['path'])) {
                continue;
            }

            $info = @getimagesize($src['path']);
            if ($info && $info[0] > 0 && $info[1] > 0) {
                // First valid logo = header img (highest priority)
                if ($src['forHeader']) {
                    $img_logo = '<img src="'.$src['url'].'" alt="{WEBTITLE}" width="'.$info[0].'" height="'.$info[1].'">';
                }
                // Set JSON-LD logo only if not already set
                if (!isset(Gcms::$site['logo'])) {
                    Gcms::$site['logo'] = [
                        '@type' => 'ImageObject',
                        'url' => $src['url'],
                        'width' => $info[0],
                        'height' => $info[1]
                    ];
                }
                if ($src['forHeader']) {
                    break;
                }
                // header logo found — stop
            }
        }

        return $img_logo;
    }

    /**
     * Set up Meta Tags
     *
     * @param object $page
     */
    private function setupMetaTags($page)
    {
        $topic = Text::htmlspecialchars($page->topic ?? '');
        $description = Text::htmlspecialchars($page->description ?? '');
        $keywords = Text::htmlspecialchars($page->keywords ?? '');
        $siteName = Text::htmlspecialchars(Text::plainText(self::$cfg->web_title));

        // Favicon
        $favicon = Gcms::favicon();

        // og:type — "website" for home/listing pages, "article" for content pages
        $ogType = (!empty($page->is_home) || empty($page->canonical) || $page->canonical === WEB_URL.'index.php')
            ? 'website'
            : 'article';

        // robots — noindex for 404 or pages that explicitly request it
        $robotsContent = (!empty($page->status) && $page->status == 404) || !empty($page->noindex)
            ? 'noindex, nofollow'
            : 'index, follow';

        // Locale — map language code to og:locale format
        $langMap = ['th' => 'th_TH', 'en' => 'en_US', 'zh' => 'zh_CN', 'ja' => 'ja_JP'];
        $ogLocale = $langMap[LANGUAGE] ?? strtolower(LANGUAGE).'_'.strtoupper(LANGUAGE);

        $meta = [
            'generator' => '<meta name="generator" content="GCMS AJAX CMS design by https://gcms.in.th">',
            'robots' => '<meta name="robots" content="'.$robotsContent.'">',
            'description' => '<meta name="description" content="'.$description.'">',
            'keywords' => !empty($keywords) ? '<meta name="keywords" content="'.$keywords.'">' : '',
            'og:locale' => '<meta property="og:locale" content="'.$ogLocale.'">',
            'og:type' => '<meta property="og:type" content="'.$ogType.'">',
            'og:title' => '<meta property="og:title" content="'.$topic.'">',
            'og:description' => '<meta property="og:description" content="'.$description.'">',
            'og:site_name' => '<meta property="og:site_name" content="'.$siteName.'">',
            'icon' => '<link rel="icon" href="'.$favicon['url'].'" type="'.$favicon['type'].'">'
        ];

        // Apple touch icon (PNG only — iOS ignores .ico; fallback to a PNG favicon)
        if (is_file(ROOT_PATH.DATA_FOLDER.'image/apple-touch-icon.png')) {
            $meta['apple-touch-icon'] = '<link rel="apple-touch-icon" href="'.WEB_URL.DATA_FOLDER.'image/apple-touch-icon.png">';
        } elseif ($favicon['type'] === 'image/png') {
            $meta['apple-touch-icon'] = '<link rel="apple-touch-icon" href="'.$favicon['url'].'">';
        }

        // OG image — use page image, fallback to site logo
        if (empty($page->image_src) && isset(Gcms::$site['logo']['url'])) {
            $page->image_src = Gcms::$site['logo']['url'];
        }
        if (!empty($page->image_src)) {
            // Only call getimagesize for local files to avoid slow network requests
            $localPath = str_replace(WEB_URL, ROOT_PATH, $page->image_src);
            $info = is_file($localPath) ? @getimagesize($localPath) : false;
            $meta['og:image'] = '<meta property="og:image" content="'.Text::htmlspecialchars($page->image_src).'">';
            $meta['og:image:alt'] = '<meta property="og:image:alt" content="'.$topic.'">';
            if ($info) {
                $meta['og:image:width'] = '<meta property="og:image:width" content="'.$info[0].'">';
                $meta['og:image:height'] = '<meta property="og:image:height" content="'.$info[1].'">';
                $meta['og:image:type'] = '<meta property="og:image:type" content="'.$info['mime'].'">';
            }
            $meta['twitter:card'] = '<meta name="twitter:card" content="summary_large_image">';
            $meta['twitter:image'] = '<meta name="twitter:image" content="'.Text::htmlspecialchars($page->image_src).'">';
        } else {
            $meta['twitter:card'] = '<meta name="twitter:card" content="summary">';
        }
        $meta['twitter:title'] = '<meta name="twitter:title" content="'.$topic.'">';
        $meta['twitter:description'] = '<meta name="twitter:description" content="'.$description.'">';

        // Canonical + og:url
        if (isset($page->canonical)) {
            $canonical = Text::htmlspecialchars($page->canonical);
            $meta['canonical'] = '<link rel="canonical" href="'.$canonical.'">';
            $meta['og:url'] = '<meta property="og:url" content="'.$canonical.'">';
            $meta['twitter:url'] = '<meta name="twitter:url" content="'.$canonical.'">';
        }

        // Facebook App ID (numeric only — skip a stray page URL saved by mistake)
        if (preg_match('/^\d+$/', (string) self::$cfg->facebook_appId)) {
            $meta['og:app_id'] = '<meta property="fb:app_id" content="'.Text::htmlspecialchars(self::$cfg->facebook_appId).'">';
        }

        // Google site verification
        if (!empty(self::$cfg->google_site_verification)) {
            $meta['google_site_verification'] = '<meta name="google-site-verification" content="'.Text::htmlspecialchars(self::$cfg->google_site_verification).'">';
        }

        // PWA
        if (!empty(self::$cfg->theme_color)) {
            $meta['manifest'] = '<link rel="manifest" href="'.WEB_URL.'manifest.php">';
            $meta['theme-color'] = '<meta name="theme-color" content="'.Text::htmlspecialchars(self::$cfg->theme_color).'">';
            $meta['serviceworker'] = '<script>if("serviceWorker" in navigator)navigator.serviceWorker.register("'.WEB_URL.'sw.js");</script>';
        }

        // Analytics & Ads (non-admin only)
        if (!$this->isAdmin) {
            if (!empty(self::$cfg->google_ads_code)) {
                $meta['adsense'] = '<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-'.Text::htmlspecialchars(self::$cfg->google_ads_code).'" crossorigin="anonymous"></script>';
            }
            if (!empty(self::$cfg->google_tag)) {
                $gtag = Text::htmlspecialchars(self::$cfg->google_tag);
                $meta['gtag'] = '<script async src="https://www.googletagmanager.com/gtag/js?id='.$gtag.'"></script>';
                $meta['gtag'] .= '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","'.$gtag.'");</script>';
            }
        }

        // Module scripts/styles — CSS in head, JS deferred to footer
        $footerScripts = [];

        $themePath = ROOT_PATH.Template::get();
        $themeUrl = Template::getUrl();
        foreach (Gcms::$module->getInstalledOwners() as $owner => $modules) {
            if (is_file(ROOT_PATH.'modules/'.$owner.'/script.js')) {
                // ?v = mtime: *.js is cached for a week, a changed script must reach returning visitors
                $meta['script_modules_'.$owner] = '<script src="'.WEB_URL.'modules/'.$owner.'/script.js?v='.filemtime(ROOT_PATH.'modules/'.$owner.'/script.js').'"></script>';
            }
            if ($themePath !== ROOT_PATH && is_file($themePath.$owner.'/style.css')) {
                $meta['style_modules_'.$owner] = '<link rel="stylesheet" href="'.$themeUrl.$owner.'/style.css">';
            }
        }

        $path = ROOT_PATH.'widgets/';
        if (is_dir($path)) {
            foreach (scandir($path) as $name) {
                if ($name[0] !== '.') {
                    // ?v = mtime, same as the module scripts above
                    if (is_file($path.'/'.$name.'/script.js')) {
                        $meta['script_widgets_'.$name] = '<script src="'.WEB_URL.'widgets/'.$name.'/script.js?v='.filemtime($path.'/'.$name.'/script.js').'"></script>';
                    }
                    if (is_file($path.'/'.$name.'/style.css')) {
                        $meta['style_widgets_'.$name] = '<link rel="stylesheet" href="'.WEB_URL.'widgets/'.$name.'/style.css?v='.filemtime($path.'/'.$name.'/style.css').'">';
                    }
                }
            }
        }

        // B/W Mode — filter on <html>: the root element is exempt from the
        // containing block a filter creates, so position:fixed stays intact.
        $bw = max(0, min(100, (int) self::$cfg->bw_mode));
        if ($bw > 0) {
            $meta['bw_mode'] = '<style>html{filter:grayscale('.$bw.'%)}</style>';
        }

        // SPA mode: js/main.js turns PageNavigator on only when the page says so
        if (self::spaMode()) {
            $meta['page_navigation'] = '<meta name="page-navigation" content="spa">';
        }

        // Remove empty entries
        $meta = array_filter($meta);
        foreach (self::PAGE_META as $key) {
            if (isset($meta[$key])) {
                $meta[$key] = preg_replace('/^<(meta|link)\b/', '<$1 data-page-meta', $meta[$key], 1);
            }
        }

        // Add Meta Tags to head
        Gcms::$view->setMetas($meta);

        // Add Javascripts to footer
        if (!empty($footerScripts)) {
            Gcms::$view->setFooterMetas($footerScripts);
        }
    }

    /**
     * Export data to HTML
     * or, when PageNavigator (Now.js) asks for it, only the part of the page that changes
     *
     * @param object  $page
     * @param Request $request
     */
    private function sendResponse($page, Request $request)
    {
        $response = new Response();
        $partial = $request->getHeaderLine('X-Partial-Page') === '1';

        // Maintenance/Intro mode: $page is null, View handles its own rendering
        if ($page === null) {
            if ($partial) {
                $this->sendPartial($response, ['reload' => true]);
                return;
            }
            $response = $response->withContent(Gcms::$view->renderHTML());
            $response->send();
            return;
        }

        if (isset($page->status) && $page->status == 404) {
            $response = $response->withStatus(404)->withAddedHeader('Status', '404 Not Found');
        }
        if ($this->publicPage && !$partial && !headers_sent()) {
            // session_start() sends no-store with every page, which keeps it out of the browser's
            // back/forward cache. Still asked for again on every visit (no-cache), never kept by a
            // proxy (private); after a login or a language change the kept copy no longer matches
            // (Vary), and js/main.js reloads a page restored from the back/forward cache
            header('Cache-Control: private, no-cache');
            header('Vary: Cookie', false);
        }
        $menu = isset($page->module) ? $page->module : 'home';
        if ($partial) {
            // A language switch changes the whole page (menus, header, footer), not only #main;
            // with SPA mode turned off since the reader's page was loaded, it reloads once
            $main = isset($request->getQueryParams()['lang']) || !self::spaMode() ? null : Gcms::$view->renderMain($menu);
            $this->sendPartial($response, $main === null ? ['reload' => true] : [
                'title' => html_entity_decode(strip_tags((string) $page->topic), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'content' => $main['content'],
                'head' => $main['head'],
                // module/alias of the page — the menu item marked "select"
                'menu' => $menu
            ]);
            return;
        }
        $response = $response->withContent(Gcms::$view->renderWeb($menu));
        $response->send();
    }

    /**
     * SPA mode (General Settings): pages load without a reload. Never while a
     * Google AdSense code is set — AdSense places its ads once per page load.
     *
     * @return bool
     */
    private static function spaMode()
    {
        return !empty(self::$cfg->spa_mode) && empty(self::$cfg->google_ads_code);
    }

    /**
     * Answer for PageNavigator (Now.js): JSON, marked with the header it asked with.
     * The same URL also answers with the full page, so caches must keep the two apart.
     *
     * @param Response $response
     * @param array    $payload
     */
    private function sendPartial(Response $response, array $payload)
    {
        $response->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withHeader('X-Partial-Page', '1')
            ->withHeader('Vary', 'X-Partial-Page')
            ->withHeader('Cache-Control', 'no-store')
            ->withContent(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE))
            ->send();
    }

    /**
     * รูปของไซต์ใน datas/images/ (company_logo, site_logo)
     *
     * ไซต์ที่ย้ายมาจาก GCMS เดิมยังมีรูปเหล่านี้ที่ datas/image/ ซึ่งหน้าตั้งค่ามองไม่เห็น
     * พบครั้งแรกจะคัดลอกไป datas/images/ ให้ (ไฟล์เดิมยังอยู่) หลังจากนั้นหน้าแรกกับหน้าตั้งค่าใช้ไฟล์เดียวกัน
     *
     * @param string $item
     *
     * @return string|null ที่อยู่ใต้ DATA_FOLDER หรือ null ถ้าไม่มีรูป
     */
    private static function siteImage($item)
    {
        $file = \Gcms\Api::storedImage('images/'.$item);
        if ($file !== null) {
            return $file;
        }
        $legacy = \Gcms\Api::storedImage('image/'.$item);
        if ($legacy === null) {
            return null;
        }
        $target = 'images/'.$item.substr($legacy, strrpos($legacy, '.'));
        if (\Kotchasan\File::makeDirectory(ROOT_PATH.DATA_FOLDER.'images/') && @copy(ROOT_PATH.DATA_FOLDER.$legacy, ROOT_PATH.DATA_FOLDER.$target)) {
            return $target;
        }

        // คัดลอกไม่ได้ (สิทธิ์โฟลเดอร์) ใช้ไฟล์เดิมไปก่อน หน้าแรกยังมีโลโก้
        return $legacy;
    }
}
