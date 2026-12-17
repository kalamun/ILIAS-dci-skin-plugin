<?php
/**
 * Convert standard menus to customized ones
 * also adding progress indications
 */

    class dciSkin_menu
    {
    const LANGUAGE_TOKEN = 'dci_lang_token';

    public static function apply_mainbar($html)
    {
        $html = self::remove_empty_elements($html);

        global $DIC;
        $ctrl           = $DIC->ctrl();
        $user           = $DIC->user();
        $repositoryTree = $DIC->repositoryTree();

        // URL SHORT CODES
        $user_courses = null;
        if (strpos($html, "#TRAINING_CENTER_URI#") !== false) {
            $centers = [];
            $user_courses = self::getCoursesOfUser($user->getId(), false);
            foreach ($user_courses as $user_course) {
                $center = $repositoryTree->getParentNodeData($user_course['ref_id']);
                if (! isset($centers[$center['ref_id']])) {
                    $centers[$center['ref_id']] = $center;
                    
                    $ctrl->setParameterByClass("ilrepositorygui", "ref_id", $center['ref_id']);
                    $permalink = $ctrl->getLinkTargetByClass("ilrepositorygui", "");
                    $centers[$center['ref_id']]['permalink'] = $permalink;
                }
            }

            if (count($centers) === 0) {
                $html = self::remove_element("#TRAINING_CENTER_URI#", $html);
                
            } else if (count($centers) === 1) {
                $my_center_uri = array_values($centers)[0]['permalink'];
                $html          = str_replace("#TRAINING_CENTER_URI#", $my_center_uri, $html);

            } else {
                $subelements = [];
                foreach ($centers as $center) {
                    $subelements[] = [
                        "title"     => $center['title'],
                        "permalink" => $center['permalink'],
                    ];
                }
                $html = self::add_subelements("#TRAINING_CENTER_URI#", $subelements, $html);

            }
        }

        if (strpos($html, "#COURSES_URI#") !== false) {
            $user_courses   = $user_courses ?? self::getCoursesOfUser($user->getId(), false);

            if (count($user_courses) === 0) {
                $html = self::remove_element("#COURSES_URI#", $html);

            } else if (count($user_courses) === 1) {
                $ctrl->setParameterByClass("ilrepositorygui", "ref_id", array_values($user_courses)[0]['ref_id']);
                $my_courses_uri = $ctrl->getLinkTargetByClass("ilrepositorygui", "");
                $html           = str_replace("#COURSES_URI#", '/' . $my_courses_uri, $html);

            } else {
                $subelements = [];
                foreach ($user_courses as $user_course) {
                    $ctrl->setParameterByClass("ilrepositorygui", "ref_id", $user_course['ref_id']);
                    $my_courses_uri = $ctrl->getLinkTargetByClass("ilrepositorygui", "");

                    $subelements[] = [
                        "title"     => $user_course['title'],
                        "permalink" => $my_courses_uri,
                    ];
                }
                $html = self::add_subelements("#COURSES_URI#", $subelements, $html);

            }
        }

        return $html;
    }

    /* return language selector HTML code, currently used on layout.php */
    public static function get_language_selector()
    {
        global $DIC;
        $language = $DIC->language();

        // LANGUAGE MENU
        $current_language    = $DIC->language()->getContentLanguage();
        $available_languages = $DIC->language()->getInstalledLanguages();

        // links = current query, without a previous language change nor the ilCtrl
        // token (a click must not replay the command of the current page)
        $query_params = $DIC->http()->request()->getQueryParams();
        unset($query_params['set_language'], $query_params[self::LANGUAGE_TOKEN], $query_params['lang'], $query_params['rtoken']);

        // registered users: the preference is written by check_for_language_update(),
        // which requires a token bound to the session. Anonymous visitors (login
        // page): the language of the session is switched by ILIAS itself (?lang=xx).
        $user = $DIC->user();
        $is_anonymous = ! $user->getId() || $user->getId() == ANONYMOUS_USER_ID;
        $token = $is_anonymous ? null : self::get_language_token();

        $language_labels = [
            "en" => "English",
            "fr" => "Français",
            "it" => "Italiano",
            "es" => "Español",
            "de" => "Deutsch",
        ];

        ob_start();

        ?>
        <div class="dci-language-selector">
        <?php
            foreach ($available_languages as $language) {
                    $href = '?' . http_build_query(array_merge(
                        $query_params,
                        $is_anonymous ? ['lang' => $language] : ['set_language' => $language, self::LANGUAGE_TOKEN => $token]
                    ));
                    ?>
            <a href="<?php echo htmlspecialchars($href, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $language == $current_language ? 'class="selected"' : ''; ?>>
            <?php echo htmlspecialchars($language_labels[$language] ?? $language, ENT_QUOTES, 'UTF-8'); ?>
            </a>
            <?php
                }
                    ?>
        </div>
        <?php

        return ob_get_clean();
    }

    public static function apply_metabar($html)
    {
        self::check_for_language_update();
        $html = self::remove_empty_elements($html);

        global $DIC;
        $html = dciSkin_layout::apply_custom_placeholders($html);

        // always display inbox link
        if (strpos($html, "icon-mail") === false) {
            $inbox_link = "ilias.php?baseClass=ilMailGUI";
            $inbox_html = '<li class="dci-mainbar-li" role="none">
                <a href="' . $inbox_link . '">
                <button class="btn btn-bulky" role="menuitem" aria-haspopup="true">
                    <span class="glyph" aria-label="Notifications" role="img">
                    <span class="icon icon-mail" aria-hidden="true"></span>
                    </span>
                </button>
                </a>
                </li>';
            $html = substr_replace($html, $inbox_html . '<li ', strpos($html, '<li '), 4);
        }

        return $html;
    }

    /**
     * Token of the language links: the CSRF token of ilCtrl for the session.
     */
    protected static function get_language_token(): string
    {
        static $token = null;
        $token ??= (new ilCtrlTokenRepository())->getToken()->getToken();
        return $token;
    }

    /**
     * ?set_language=xx&dci_lang_token=... (language selector): writes the language
     * preference of the registered user, then reloads the page without these
     * parameters. Only installed languages, only with the session token.
     */
    public static function check_for_language_update()
    {
        static $checked = false;
        if ($checked || ! isset($_GET['set_language'])) {
            return false;
        }
        $checked = true;

        global $DIC;
        $user = $DIC->user();

        $lang  = is_string($_GET['set_language']) ? strtolower($_GET['set_language']) : '';
        $token = is_string($_GET[self::LANGUAGE_TOKEN] ?? null) ? $_GET[self::LANGUAGE_TOKEN] : '';

        if ($lang === ''
            || ! $user->getId()
            || $user->getId() == ANONYMOUS_USER_ID
            || ! in_array($lang, $DIC->language()->getInstalledLanguages(), true)
            || $token === ''
            || ! hash_equals(self::get_language_token(), $token)) {
            return false;
        }

        $user->writePref('language', $lang);
        $user->setLanguage($lang);

        $params = $DIC->http()->request()->getQueryParams();
        unset($params['set_language'], $params[self::LANGUAGE_TOKEN]);
        $script = basename((string) parse_url((string) ($_SERVER['SCRIPT_NAME'] ?? 'ilias.php'), PHP_URL_PATH)) ?: 'ilias.php';
        // relative target: ilCtrl prepends ILIAS_HTTP_PATH and ends the request properly
        $DIC->ctrl()->redirectToURL($script . (count($params) > 0 ? '?' . http_build_query($params) : ''));
        return true;
    }

    public static function remove_empty_elements($html)
    {
        $dom            = new DomDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_use_internal_errors($internalErrors);
        $finder = new DomXPath($dom);

        foreach ($finder->query('//li[contains(@class, "dci-mainbar-li")]') as $menu_element) {
            $a = $finder->query('.//a', $menu_element);
            if ($a->length == 0) {
                $menu_element->parentNode->removeChild($menu_element);
            }
        }

        $html = str_replace('<?xml encoding="utf-8" ?>', "", $dom->saveHTML());
        $html = preg_replace('/<!DOCTYPE[^>]*>/i', "", $html);
        $html = str_replace("<html><body>", "", $html);
        $html = str_replace("</body></html>", "", $html);

        return $html;
    }

    public static function remove_element($short_code, $html)
    {
        $dom            = new DomDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_use_internal_errors($internalErrors);
        $finder = new DomXPath($dom);

        foreach ($finder->query('//li/a[contains(@href, "' . $short_code . '")]') as $menu_element) {
            $menu_element->parentNode->removeChild($menu_element);
        }

        $html = str_replace('<?xml encoding="utf-8" ?>', "", $dom->saveHTML());
        $html = preg_replace('/<!DOCTYPE[^>]*>/i', "", $html);
        $html = str_replace("<html><body>", "", $html);
        $html = str_replace("</body></html>", "", $html);

        return $html;
    }

    public static function add_subelements($short_code, $elements, $html)
    {
        $dom            = new DomDocument();
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        libxml_use_internal_errors($internalErrors);
        $finder = new DomXPath($dom);

        foreach ($finder->query('//li/a[contains(@href, "' . $short_code . '")]') as $menu_element) {
            $menu_element->setAttribute("href", "#");
        }

        $submenu = $dom->createElement('div');
        $submenu->setAttribute('class', 'dci-mainbar-li-submenu');
        $inner = $dom->createElement('div');
        $inner->setAttribute('class', 'dci-main-slate');

        foreach ($elements as $element) {
            // text node: a title containing "&" must not be parsed as an entity
            $a = $dom->createElement('a');
            $a->appendChild($dom->createTextNode((string) $element['title']));
            $a->setAttribute("href", $element['permalink']);
            $inner->appendChild($a);
        }

        $submenu->appendChild($inner);
        $menu_element->appendChild($submenu);

        $html = str_replace('<?xml encoding="utf-8" ?>', "", $dom->saveHTML());
        $html = preg_replace('/<!DOCTYPE[^>]*>/i', "", $html);
        $html = str_replace("<html><body>", "", $html);
        $html = str_replace("</body></html>", "", $html);

        return $html;
    }

    /**
     * TODO: the following code is used in various plugins, and it could be optimized
     */

    public static function getCoursesOfUser(
        int $a_user_id,
        bool $a_add_path = false
    ): array {

        // the key depends on the user and on the path option
        $from_cache = dciSkin_cache::get('dciSkin_menu::getCoursesOfUser', (int) $a_add_path, $a_user_id);
        if (dciSkin_cache::is_valid($from_cache)) {
            return $from_cache;
        }

        global $DIC;
        $tree = $DIC->repositoryTree();
        $db   = $DIC->database();

        // see ilPDSelectedItemsBlockGUI

        $items = ilParticipants::_getMembershipByType($a_user_id, ['crs']);
        if (count($items) === 0) {
            dciSkin_cache::add('dciSkin_menu::getCoursesOfUser', [], (int) $a_add_path, $a_user_id);
            return [];
        }

        $repo_title = $tree->getNodeData(ROOT_FOLDER_ID);
        $repo_title = $repo_title["title"];
        if ($repo_title == "ILIAS") {
            $repo_title = "Repository"; //$this->lng->txt("repository");
        }

        // references and offline status of all the courses in one query, no full
        // course objects and no learning progress (only the title and the link are
        // used by the callers)
        $course_rows = [];
        $res = $db->query(
            "SELECT r.ref_id, r.obj_id, o.offline FROM object_reference r JOIN object_data o ON o.obj_id = r.obj_id"
            . " WHERE r.deleted IS NULL AND " . $db->in('r.obj_id', $items, false, 'integer') . " ORDER BY r.ref_id"
        );
        while ($row = $db->fetchAssoc($res)) {
            // last reference, as array_pop(ilObject::_getAllReferences())
            $course_rows[(int) $row['obj_id']] = $row;
        }
        $DIC['ilObjDataCache']->preloadObjectCache(array_keys($course_rows));
        // activation periods of all the courses in one query (read below by reference)
        ilObjectActivation::preloadData(array_map('intval', array_column($course_rows, 'ref_id')));

        $references = [];
        foreach ($items as $obj_id) {
            $obj_id = (int) $obj_id;
            if (! isset($course_rows[$obj_id])) {
                continue;
            }
            $ref_id = (int) $course_rows[$obj_id]['ref_id'];

            if ((int) $course_rows[$obj_id]['offline'] === 1) {
                continue;
            }

            // as ilObjCourseAccess::_isActivated($obj_id, $visible, false), with the
            // reference already known and the preloaded activation data
            $activation = ilObjectActivation::getItem($ref_id);
            if ((int) $activation['timing_type'] === ilObjectActivation::TIMINGS_ACTIVATION
                && (time() < (int) $activation['timing_start'] || time() > (int) $activation['timing_end'])) {
                continue;
            }

            $references[$ref_id] = [
                'ref_id' => $ref_id,
                'obj_id' => $obj_id,
                'title'  => ilObject::_lookupTitle($obj_id),
            ];

            if ($a_add_path) {
                $path = [];
                foreach ($tree->getPathFull($ref_id) as $item) {
                    $path[] = $item["title"];
                }
                // top level comes first
                if (count($path) === 2) {
                    $path[0] = 0;
                } else {
                    $path[0] = 1;
                }
                $references[$ref_id]["path_sort"] = implode("__", $path);
                array_shift($path);
                array_pop($path);
                if (! count($path)) {
                    array_unshift($path, $repo_title);
                }
                $references[$ref_id]["path"] = implode(" &rsaquo; ", $path);
            }
        }

        // The learning objectives and the LP status (ilTrQuery::getObjectsStatusForUser(),
        // which recomputes the status of every member of the courses) are no longer
        // computed: nothing reads them.

        dciSkin_cache::add('dciSkin_menu::getCoursesOfUser', $references, (int) $a_add_path, $a_user_id);

        return $references;
    }

    protected static function parseObjectives(
        int $a_obj_id,
        int $a_user_id
    ): array {
        $res = [];

        // we need the collection for the correct order
        $coll_objtv = new ilLPCollectionOfObjectives($a_obj_id, ilLPObjSettings::LP_MODE_OBJECTIVES);
        $coll_objtv = $coll_objtv->getItems();
        if ($coll_objtv) {
            // #13373
            $lo_results = static::parseLOUserResults($a_obj_id, $a_user_id);

            $lo_ass = ilLOTestAssignments::getInstance($a_obj_id);

            $tmp = [];

            foreach ($coll_objtv as $objective_id) {
                /** @var array $title */
                $title = ilCourseObjective::lookupObjectiveTitle($objective_id, true);

                $tmp[$objective_id] = [
            "id"    => $objective_id,
            "title" => $title["title"],
            "desc"  => $title["description"],
            "itest" => $lo_ass->getTestByObjective($objective_id, ilLOSettings::TYPE_TEST_INITIAL),
            "qtest" => $lo_ass->getTestByObjective($objective_id, ilLOSettings::TYPE_TEST_QUALIFIED),
                ];

                if (array_key_exists($objective_id, $lo_results)) {
            $lo_result                         = $lo_results[$objective_id];
            $tmp[$objective_id]["user_id"]     = $lo_result["user_id"];
            $tmp[$objective_id]["result_perc"] = $lo_result["result_perc"] ?? null;
            $tmp[$objective_id]["limit_perc"]  = $lo_result["limit_perc"] ?? null;
            $tmp[$objective_id]["status"]      = $lo_result["status"] ?? null;
            $tmp[$objective_id]["type"]        = $lo_result["type"] ?? null;
            $tmp[$objective_id]["initial"]     = $lo_result["initial"] ?? null;
                }
            }

            // order
            foreach ($coll_objtv as $objtv_id) {
                $res[] = $tmp[$objtv_id];
            }
        }

        return $res;
    }

    // see ilContainerObjectiveGUI::parseLOUserResults()
    protected static function parseLOUserResults(
        int $a_course_obj_id,
        int $a_user_id
    ): array {
        $res            = [];
        $initial_status = "";

        $lur = new ilLOUserResults($a_course_obj_id, $a_user_id);
        foreach ($lur->getCourseResultsForUserPresentation() as $objective_id => $types) {
            // show either initial or qualified for objective
            if (isset($types[ilLOUserResults::TYPE_INITIAL])) {
                $initial_status = $types[ilLOUserResults::TYPE_INITIAL]["status"];
            }

            // qualified test has priority
            if (isset($types[ilLOUserResults::TYPE_QUALIFIED])) {
                $result            = $types[ilLOUserResults::TYPE_QUALIFIED];
                $result["type"]    = ilLOUserResults::TYPE_QUALIFIED;
                $result["initial"] = $types[ilLOUserResults::TYPE_INITIAL] ?? null;
            } else {
                $result         = $types[ilLOUserResults::TYPE_INITIAL];
                $result["type"] = ilLOUserResults::TYPE_INITIAL;
            }

            $result["initial_status"] = $initial_status;

            $res[$objective_id] = $result;
        }

        return $res;
    }

}
