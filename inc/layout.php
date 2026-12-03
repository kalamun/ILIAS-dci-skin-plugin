<?php
    /**
 * Generic layout functions
 */

    require_once __DIR__ . "/tabs.php";

    class dciSkin_layout
    {

    /**
     * Replaces the skin placeholders. $with_shortcodes = false only resolves the
     * layout placeholders (used for administrators and tutors, whose content is
     * not transformed).
     */
    public static function apply_custom_placeholders($html, $with_shortcodes = true)
    {
        // Called for every template ILIAS loads: only do the work when the
        // template contains one of the placeholders.
        $has_shortcode = $with_shortcodes && strpos($html, "[USER_NAME]") !== false;
        if (! $has_shortcode
            && strpos($html, "{BODY_CLASS}") === false
            && strpos($html, "{SKIN_URI}") === false
            && strpos($html, "{DOM_JS_VERSION}") === false
            && strpos($html, "{DCI_HOMEPAGE_URL}") === false
            && strpos($html, "{LANGUAGE_SELECTOR}") === false) {
            return $html;
        }

        global $DIC;
        $user = $DIC->user();

        if (strpos($html, "{BODY_CLASS}") !== false) {
            $html = str_replace("{BODY_CLASS}", self::get_body_class(), $html);
        }

        // relative to ILIAS_HTTP_PATH, like the core skin resources
        $html = str_replace("{SKIN_URI}", "./Customizing/skin/dci", $html);

        // cache busting for the skin's script: changes whenever dom.js is modified
        if (strpos($html, "{DOM_JS_VERSION}") !== false) {
            $dom_js = __DIR__ . '/../../../../../../../skin/dci/js/dom.js';
            $html = str_replace("{DOM_JS_VERSION}", (string) (@filemtime($dom_js) ?: 0), $html);
        }

        $html = str_replace("{DCI_HOMEPAGE_URL}", htmlspecialchars(self::get_homepage_url(), ENT_QUOTES, 'UTF-8'), $html);

        if (strpos($html, "{LANGUAGE_SELECTOR}") !== false) {
            static $language_selector = null;
            $language_selector ??= dciSkin_menu::get_language_selector();
            $html = str_replace("{LANGUAGE_SELECTOR}", $language_selector, $html);
        }

        // short codes
        if ($has_shortcode) {
            $name = (string) $user->getFirstName();
            $html = str_replace("[USER_NAME]", htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), $html);
        }

        return $html;
    }

    /**
     * Body classes of the current page, computed once per request (per command class).
     */
    public static function get_body_class()
    {
        global $DIC;
        static $body_classes = [];

        $cmd_class = strtolower((string) $DIC->ctrl()->getCmdClass());
        if (isset($body_classes[$cmd_class])) {
            return $body_classes[$cmd_class];
        }

        $body_class = [];

        $is_login_page = $cmd_class === "ilstartupgui";
        $is_legal_documents_page = $cmd_class === "illegaldocumentsagreementgui";

        if ($is_login_page) {
            $body_class[] = strtolower((string) ($_GET['cmd'] ?? '')) == "showlogout" ? "is_logout" : "is_login";
        } elseif ($is_legal_documents_page) {
            $body_class[] = "is_legal_doc";
        } elseif ((isset($_GET['baseClass']) && strtolower($_GET['baseClass']) == "ilmailgui")
            || (isset($_GET['cmdClass']) && (strtolower($_GET['cmdClass']) == "ilmailfoldergui" || strtolower($_GET['cmdClass']) == "showmail"))) {
            $body_class[] = "is_inbox";
        } elseif (isset($_GET['cmdClass']) && (strtolower($_GET['cmdClass']) == "iltestevaluationgui" || strtolower($_GET['cmdClass']) == "ilobjtestgui")) {
            $body_class[] = "is_test";
        } elseif (isset($_GET['baseClass']) && strtolower($_GET['baseClass']) == "ilexercisehandlergui") {
            $body_class[] = "is_excercise";
        } elseif (isset($_GET['cmdClass']) && strtolower($_GET['cmdClass']) == "ilusercertificategui") {
            $body_class[] = "is_certificate";
        } else {
            $body_class[] = "is_page";
        }

        // Walking the repository tree here can throw on corrupted/orphaned tree
        // entries (see ilTree::getNodeData()). That must never prevent the
        // placeholder substitutions - a page with a plain body class is
        // fine, a page with a literal unresolved {SKIN_URI} is broken (missing
        // CSS/JS entirely).
        try {
            $root_course = isset($_GET['ref_id']) ? dciSkin_tabs::getRootCourse($_GET['ref_id']) : false;
            // the ref_id comes from the URL: only for a course the user can read
            if ($root_course !== false && $DIC->access()->checkAccess('read', '', (int) $root_course['ref_id'])) {
                $body_class[] = "is_course";
            }
        } catch (\Throwable $e) {
            error_log('[DciSkin] getRootCourse() failed for ref_id ' . (int) ($_GET['ref_id'] ?? 0) . ': ' . $e->getMessage());
        }

        return $body_classes[$cmd_class] = implode(" ", $body_class);
    }

    /**
     * Homepage URL setting, if it is a safe link target: http(s) URL or a path
     * relative to the ILIAS installation. Anything else (javascript:, data:, ...)
     * is ignored.
     */
    public static function get_homepage_url()
    {
        global $DIC;
        static $url = null;
        if ($url === null) {
            $url = self::sanitize_url((string) $DIC['ilias']->getSetting("dci_homepage_url"));
        }
        return $url;
    }

    public static function sanitize_url($url)
    {
        $url = trim((string) $url);
        if ($url === "" || preg_match('/[\x00-\x20\x7f\\\\<>"\']/', $url)) {
            return "";
        }
        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : "";
        }
        // relative path: no scheme (no ':' before the first '/', '?' or '#') and not protocol-relative
        if (strpos($url, '//') === 0 || preg_match('#^[^/?\#]*:#', $url)) {
            return "";
        }
        return $url;
    }

    public static function remove_default_cards($html)
    {
        $dom            = new DomDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_use_internal_errors($internalErrors);
        $finder = new DomXPath($dom);

        // remove card container
        $card_container = $finder->query('//div[contains(@class, "ilContainerBlock")]');
        if (! empty($card_container[0])) {
            $card_container[0]->parentNode->removeChild($card_container[0]);
        }

        $html = str_replace('<?xml encoding="utf-8" ?>', "", $dom->saveHTML());
        $html = preg_replace('/<!DOCTYPE[^>]*>/i', "", $html);
        $html = str_replace("<html><body>", "", $html);
        $html = str_replace("</body></html>", "", $html);

        return $html;
    }

    /**
     * remove_default_cards() then cleanup_dead_code(), with a single parse of the
     * container page instead of two.
     */
    public static function clean_container_page($html)
    {
        $dom            = new DomDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_use_internal_errors($internalErrors);
        $finder = new DomXPath($dom);

        // remove card container
        $card_container = $finder->query('//div[contains(@class, "ilContainerBlock")]');
        if (! empty($card_container[0])) {
            $card_container[0]->parentNode->removeChild($card_container[0]);
        }

        // remove the "show advanced content" link
        $show_adv_content = $finder->query('//a[contains(@id, "ilPageShowAdvContent")]');
        if (! empty($show_adv_content[0])) {
            $show_adv_content[0]->parentNode->removeChild($show_adv_content[0]);
        }

        $html = str_replace('<?xml encoding="utf-8" ?>', "", $dom->saveHTML());
        $html = preg_replace('/<!DOCTYPE[^>]*>/i', "", $html);
        $html = str_replace("<html><body>", "", $html);
        $html = str_replace("</body></html>", "", $html);

        // replace converted <center> tag, since is commonly used by DCI
        $html = str_replace('&lt;center&gt;', "<center>", $html);
        $html = str_replace('&lt;/center&gt;', "</center>", $html);

        // the second serialisation of the two separate parses added a final line break
        return $html . "\n";
    }

    public static function add_login_thumbnail($html)
    {
        /* not possible to use xpath here without breaking ILIAS */
        $placeholder        = '{LOGIN_THUMBNAIL}';
        $placeholder_status = '{LOGIN_THUMBNAIL_STATUS}';
        if (strpos($html, $placeholder) !== false || strpos($html, $placeholder_status) !== false) {
            $file_path = dirname(__DIR__) . '/minarm_login.jpg';
            $file_url  = './Customizing/global/plugins/Services/UIComponent/UserInterfaceHook/DciSkin/minarm_login.jpg';
            if (file_exists($file_path)) {
                $html = str_replace($placeholder, '<img class="login-thumbnail" src="' . $file_url . '" />', $html);
                $html = str_replace($placeholder_status, 'visible', $html);
            } else {
                $html = str_replace($placeholder, '<img class="login-thumbnail" src="' . $file_url . '" />', $html);
                $html = str_replace($placeholder_status, 'hidden', $html);
            }
        }

        return $html;
    }

    public static function cleanup_dead_code($html)
    {
        $dom            = new DomDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_use_internal_errors($internalErrors);
        $finder = new DomXPath($dom);

        // remove card container
        $card_container = $finder->query('//a[contains(@id, "ilPageShowAdvContent")]');
        if (! empty($card_container[0])) {
            $card_container[0]->parentNode->removeChild($card_container[0]);
        }

        $html = str_replace('<?xml encoding="utf-8" ?>', "", $dom->saveHTML());
        $html = preg_replace('/<!DOCTYPE[^>]*>/i', "", $html);
        $html = str_replace("<html><body>", "", $html);
        $html = str_replace("</body></html>", "", $html);
        
        // replace converted <center> tag, since is commonly used by DCI
        $html = str_replace('&lt;center&gt;', "<center>", $html);
        $html = str_replace('&lt;/center&gt;', "</center>", $html);

        return $html;
    }

    /**
     * Load third-party assets (currently Splide) on every page. ilDciSkinPlugin
     * is a UserInterfaceHook plugin, so ilPageComponentPlugin::getJavascriptFiles()/
     * getCssFiles() (only called by ilPCPlugged for "Plugged" page components)
     * never run for it - assets have to be injected into the rendered HTML here
     * instead, the same way apply_custom_style() appends its <style> tag.
     */
    public static function apply_vendor_assets($html, $relative_dir)
    {
        $tags = '<link rel="stylesheet" href="' . $relative_dir . '/css/splide.min.css" />'
            . '<link rel="stylesheet" href="' . $relative_dir . '/css/splide-core.min.css" />'
            . '<script src="' . $relative_dir . '/js/splide.min.js"></script>';

        return $html . $tags;
    }

    public static function apply_custom_style($html)
    {
        global $DIC;
        $style_tag = "";

        if (! empty($_GET['ref_id'])) {
            // getRootCourse() legitimately returns false when ref_id isn't
            // nested under any course (e.g. a category, the root folder, or
            // anything outside a course) - fall back the same way the "no
            // ref_id at all" branch below does instead of indexing into false.
            $root_id = dciSkin_tabs::getRootCourse($_GET['ref_id']);
            // only the style of a course the user can read (the ref_id comes from the URL)
            if ($root_id !== false && ! $DIC->access()->checkAccess('read', '', (int) $root_id['ref_id'])) {
                $root_id = false;
            }
            $obj_id  = $root_id['obj_id'] ?? $DIC->ctrl()->getContextObjId();
        } else {
            $obj_id = $DIC->ctrl()->getContextObjId();
        }

        // getContextObjId() returns null when there's no object context at all
        // (e.g. the login page, or crawler traffic hitting a bare command) -
        // there's no style to look up in that case.
        // template_show may run several times per request: the style of an object
        // is looked up once (same <style> tag appended each time, as before)
        static $style_tags = [];
        $memo_key = (string) $obj_id;
        if (array_key_exists($memo_key, $style_tags)) {
            return $html . $style_tags[$memo_key];
        }

        $style_id = empty($obj_id) ? null : ilObjStyleSheet::lookupObjectStyle($obj_id);

        if (! empty($style_id)) {
            $style  = [];
            $query  = "SELECT * FROM style_parameter WHERE ";
            $result = $DIC->database()->queryF("SELECT class, parameter, value FROM style_parameter WHERE style_id = %s AND (class='Accent' OR class='PageContainer' OR class='VAccordIHead')", ['integer'], [$style_id]);
            foreach ($DIC->database()->fetchAll($result) as $line) {
                // the values are written into a <style> element: only simple CSS
                // values (colours, lengths, keywords, functions such as rgb())
                // are accepted, anything else is ignored
                if (substr((string) $line['value'], 0, 1) !== "!"
                    && self::is_safe_css_value((string) $line['value'])
                    && preg_match('/^[a-z0-9-]+$/i', (string) $line['parameter'])
                    && preg_match('/^[a-z0-9-]+$/i', (string) $line['class'])) {
                    $style[$line['class']][$line['parameter']] = $line['value'];
                }

            }

            ob_start();
            ?>
            <style>
                :root {
                    <?php
                        foreach ($style as $class => $parameters) {
                                    foreach ($parameters as $parameter => $value) {
                                        ?>--il-<?php echo $class; ?>-<?php echo $parameter; ?>: <?php echo $value; ?>;
                            <?php
                                }
                                            }
                                        ?>
                }
            </style>
            <?php
                $style_tag = ob_get_clean();
                        }

                        $style_tags[$memo_key] = $style_tag;
                        $html .= $style_tag;
                        return $html;
                    }

                    /**
                     * Allow-list of CSS values: colours (#hex, named, rgb()/hsl()), lengths and
                     * numbers (px, em, %, ...), keywords and simple functions (calc(), var()).
                     * None of the characters that could leave the declaration or the <style>
                     * element (< > { } ; : " ' \) is accepted.
                     */
                    public static function is_safe_css_value($value)
                    {
                        $value = trim((string) $value);
                        if ($value === "" || strlen($value) > 200) {
                            return false;
                        }
                        return (bool) preg_match('/^[a-z0-9#%(),.\s+*\/-]+$/i', $value)
                            && stripos($value, 'expression') === false
                            && stripos($value, 'url') === false;
                    }

                    /**
                     * Moves the course banner of the TopBanner plugin (.xtb-banner, rendered
                     * inside #ilContentContainer) into the empty <div class="dci-course-cover">
                     * of the skin's tpl.standardpage.html, so the page is served with the
                     * banner where it belongs instead of dom.js moving it after load (which
                     * pushed the whole content down).
                     *
                     * $html is the whole page: the "template_get" output of tpl.standardpage.html.
                     * The page is not parsed and serialised again (libxml would rewrite the
                     * HTML5 page, its inline scripts and entities): the banner block is cut out
                     * with a balanced <div>/</div> scan. Anything unexpected leaves $html as is,
                     * and dom.js still moves the banner as before.
                     */
                    public static function apply_cover($html)
                    {
                        $wrapper = '<div class="dci-course-cover"></div>';
                        $wrapper_pos = strpos($html, $wrapper);
                        if ($wrapper_pos === false || strpos($html, 'xtb-banner') === false) {
                            return $html;
                        }

                        if (! preg_match('/<div\b[^>]*\bclass="[^"]*\bxtb-banner\b[^"]*"[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE, $wrapper_pos + strlen($wrapper))) {
                            return $html;
                        }
                        $start = $match[0][1];
                        $end = self::find_closing_div($html, $start + strlen($match[0][0]));
                        if ($end === null) {
                            return $html;
                        }

                        $banner = substr($html, $start, $end - $start);
                        $html = substr($html, 0, $start) . substr($html, $end);

                        // the wrapper is before the banner: its offset is unchanged
                        $insert_at = $wrapper_pos + strlen('<div class="dci-course-cover">');
                        return substr($html, 0, $insert_at) . $banner . substr($html, $insert_at);
                    }

                    /**
                     * Offset just after the </div> closing the element whose content starts
                     * at $offset, or null if the tags are not balanced.
                     */
                    protected static function find_closing_div($html, $offset)
                    {
                        $depth = 1;
                        while (preg_match('/<div\b|<\/div\s*>/i', $html, $tag, PREG_OFFSET_CAPTURE, $offset)) {
                            $offset = $tag[0][1] + strlen($tag[0][0]);
                            if ($tag[0][0][1] === '/') {
                                if (--$depth === 0) {
                                    return $offset;
                                }
                            } else {
                                $depth++;
                            }
                        }
                        return null;
                    }

                    /**
                     * Moves the plugin stylesheets that are printed inside <body> (TopBanner's
                     * topbanner.css next to the banner, Splide's CSS appended to the content by
                     * apply_vendor_assets(), possibly several times) to the end of <head>, once
                     * each and in the same order: the content they style is then never painted
                     * before them, wherever it sits in the page. The Splide script goes to
                     * <head> too, deferred: it still runs before DOMContentLoaded, when the
                     * banner's inline script mounts the carousel.
                     *
                     * $html is the whole page (see apply_cover()).
                     */
                    public static function hoist_plugin_assets($html)
                    {
                        $head_end = stripos($html, '</head>');
                        $body_start = $head_end === false ? false : stripos($html, '<body', $head_end);
                        if ($body_start === false) {
                            return $html;
                        }

                        $head = substr($html, 0, $head_end);
                        $body = substr($html, $body_start);
                        $tags = [];

                        $body = preg_replace_callback(
                            '/<link\b[^>]*\brel="stylesheet"[^>]*\bhref="([^"]*Customizing\/global\/plugins\/[^"]*)"[^>]*>/i',
                            function ($m) use (&$tags, $head) {
                                if (strpos($head, $m[1]) === false) {
                                    $tags[$m[1]] = $m[0];
                                }
                                return '';
                            },
                            $body
                        );

                        $body = preg_replace_callback(
                            '/<script\b[^>]*\bsrc="([^"]*\/DciSkin\/js\/splide\.min\.js)"[^>]*><\/script>/i',
                            function ($m) use (&$tags, $head) {
                                if (strpos($head, $m[1]) === false) {
                                    $tags[$m[1]] = '<script defer src="' . $m[1] . '"></script>';
                                }
                                return '';
                            },
                            $body
                        );

                        if ($tags === []) {
                            return $html;
                        }

                        return $head . "\t" . implode("\n\t", $tags) . "\n"
                            . substr($html, $head_end, $body_start - $head_end)
                            . $body;
                    }
            }
