<?php
/**
 * Convert standard accordions to customized ones
 * also adding progress indications
 */

class dciSkin_tabs
{

    public static function apply_custom_placeholders($html)
    {
        if (strpos($html, "{DCI_COURSE_MENU}") !== false) {
            $tabs = static::getCourseTabs();
            $output = "";
            if (!empty($tabs)) {
                $nodes = static::print_tabs_node($tabs);
                // only the course and its own page listed: the skin starts the sidebar closed
                $is_empty = substr_count($nodes, '<li ') <= 2;
                $output  = '<div class="dci-course-tabs-inner' . ($is_empty ? ' is-empty' : '') . '">';
                $output .= $nodes;
                $output .= '</div>';
            }

            $html = str_replace("{DCI_COURSE_MENU}", $output, $html);
        }

        return $html;
    }

    public static function count_cards_by_status($tabs, $status)
    {
        $cards_count = 0;
        foreach ($tabs as $page) {
            $cards_count += $page['cards_' . $status];
            if (isset($page['childs']) && count($page['childs']) > 0) {
                $cards_count += self::count_cards_by_status($page['childs'], $status);
            }
        }
        return $cards_count;
    }

    public static function print_tabs_node($tabs)
    {
        $output         = "";
        $current_ref_id = $_GET['ref_id'] ?? null;

        if (is_countable($tabs) && count($tabs) > 0
            && ($tabs[0]['root'] || array_filter($tabs, fn($tab) => $tab['ref_id'] == $current_ref_id) || array_filter($tabs, fn($tab) => $tab['parent_id'] == $current_ref_id))
        ) {
            $output .= '<ul>';

            $mandatory_cards_count = self::count_cards_by_status($tabs, "mandatory");
            $completed_cards_count = self::count_cards_by_status($tabs, "completed");

            foreach ($tabs as $tab) {
                // visible but not accessible yet (preconditions, availability): no link
                $is_locked = ! empty($tab['locked']);
                $output .= '<li class="'
                    . ($tab['current_page'] ? 'selected' : '') . ' '
                    . ($tab['root'] ? 'is-root' : '') . ' '
                    . ($tab['completed'] ? 'is-completed' : '')
                    . ($is_locked ? ' is-locked' : '')
                    . '">'
                    . ($is_locked
                        ? '<a class="is-locked" aria-disabled="true">'
                        : '<a href="' . htmlspecialchars((string) $tab['permalink'], ENT_QUOTES, 'UTF-8') . '">')
                    . '<span class="title">'
                    . htmlspecialchars((string) $tab['title'], ENT_QUOTES, 'UTF-8')
                    . '</span>'
                    . (
                    $tab['root'] ? (
                        $mandatory_cards_count > 0 ? '<span class="course-progress"><meter min="0" max="0" value=" ' . round(100 / $mandatory_cards_count * $completed_cards_count) . '"></meter></span>' : ''
                    ) : (
                        $tab['cards'] > 0
                            ? '<span class="progress' . ($tab['completed'] ? ' completed' : '') . '">'
                        . ($tab['completed'] ? '<span class="icon-done"></span>' : '')
                        . $tab['cards_completed'] . ' / ' . $tab['cards']
                        . '</span>'
                            : ''
                    )
                )
                    . '</a>';
                if ($tab['current_page'] && $tab['show_anchors']) {
                    $output .= '<div class="dci-page-navbar"></div>';
                }
                // the content of a locked tab is only counted in the progress, never listed
                if (! $is_locked) {
                    $output .= static::print_tabs_node($tab['childs']);
                }
                $output .= '</li>';
            }

            $output .= '</ul>';
        }

        return $output;
    }

    /**
     * Get the parent course, if any
     */
    public static function getRootCourse($current_ref_id)
    {
        if (empty($current_ref_id)) {
            return false;
        }

        // memorised per request: called for every template and by every component
        static $root_courses = [];
        if (array_key_exists((string) $current_ref_id, $root_courses)) {
            return $root_courses[(string) $current_ref_id];
        }

        global $DIC;
        $tree = $DIC->repositoryTree();
        $root_course = false;
        
        $parent_node_tree = ["ref_id" => $current_ref_id];
        for ($ref_id = $current_ref_id; $ref_id; $parent_node_tree = $tree->getParentNodeData($ref_id)) {
            $ref_id = isset($parent_node_tree['ref_id']) ? $parent_node_tree['ref_id'] : false;
            if (!empty($ref_id)) {
                $node_data = $DIC["tree"]->getNodeData($ref_id);
                if (empty($node_data)) {
                    break;
                }
                if ($node_data["type"] == "crs") {
                    $root_course = $node_data;
                    break;
                }
            }
        }

        return $root_courses[(string) $current_ref_id] = $root_course;
    }

    /**
     * get course tabs, which means the list of folders of the current course
     */
    public static function getCourseTabs($ref_id = null)
    {
        global $DIC;
        $current_ref_id = $ref_id ?? ($_GET['ref_id'] ?? null);
        $root_course    = static::getRootCourse($current_ref_id);

        // the ref_id may come from the URL: only for a course the user can read
        if (empty($root_course) || ! $DIC->access()->checkAccess('read', '', (int) $root_course['ref_id'])) {
            return [];
        }
        $cache_key = $root_course['ref_id'];

        $tabs = dciSkin_cache::get('dciSkin_tabs::getCourseTabs', $cache_key);
        if (! dciSkin_cache::is_valid($tabs)) {
            $tabs = static::getChildArray($cache_key, $current_ref_id);
            dciSkin_cache::add('dciSkin_tabs::getCourseTabs', $tabs, $cache_key);
        }

        // the cached menu does not depend on the current page: select it here
        return static::setCurrentPage($tabs, $_GET['ref_id'] ?? null);
    }

    protected static function setCurrentPage($tabs, $current_ref_id)
    {
        foreach ($tabs as $i => $tab) {
            // the root only is the course header: its page is listed right below it
            $tabs[$i]['current_page'] = empty($tab['root']) && $current_ref_id !== null && $tab['ref_id'] == $current_ref_id;
            if (! empty($tab['childs'])) {
                $tabs[$i]['childs'] = static::setCurrentPage($tab['childs'], $current_ref_id);
            }
        }
        return $tabs;
    }

    /**
     * @param bool $check_access false for the content of a locked folder: only counted
     *                           in the course progress, never displayed
     */
    public static function getChildArray($ref_id, $current_ref_id, $check_access = true)
    {
        if (empty($ref_id)) {
            return [];
        }

        global $DIC;
        $ctrl = $DIC->ctrl();
        $tree = $DIC->repositoryTree();
        
        $tabs = [];
        $current_ref_id = $ref_id ?? ($_GET['ref_id'] ?? null);
        
        $root_course = static::getRootCourse($current_ref_id);
        if (empty($root_course)) {
            return [];
        }

        $obj_id = (int) \ilObject::_lookupObjId((int) $ref_id);
        if (empty($obj_id) || \ilObject::lookupOfflineStatus($obj_id)) {
            return [];
        }

        // $sorting = \ilContainerSorting::lookupPositions($ref_id);
        
        $mandatory_objects = empty($root_course["obj_id"]) ? [] : \dciCourse::get_mandatory_objects($root_course["obj_id"]);
        
        $mandatory_objects_status = [];
        foreach ($mandatory_objects as $obj) {
            $mandatory_objects_status[$obj['obj_id']] = $obj['completed'];
        }

        if ($ref_id == $root_course['ref_id']) {
            $ctrl->setParameterByClass("ilrepositorygui", "ref_id", $root_course['ref_id']);
            $permalink = $ctrl->getLinkTargetByClass("ilrepositorygui", "");

            $tabs = [
                [
                    "id"              => $root_course['ref_id'],
                    "ref_id"          => $root_course['ref_id'],
                    "obj_id"          => $obj_id,
                    "title"           => $root_course["title"],
                    "permalink"       => $permalink,
                    "current_page"    => false,
                    "order"           => -2,
                    "root"            => true,
                    "parent_id"       => 0,
                    "cards"           => 0,
                    "cards_mandatory" => 0,
                    "cards_completed" => 0,
                    "show_anchors"    => false,
                    "childs"          => [],
                    "completed"       => false,
                ],
            ];

            // the page of the course itself, listed as a normal page just below the
            // course: titled by the H1 of the page, when it has one
            $course_cards     = static::getCardsOnPage($obj_id);
            $course_mandatory = array_filter($course_cards, fn($card) => isset($mandatory_objects_status[$card['obj_id']]));
            $course_completed = array_filter($course_cards, fn($card) => isset($mandatory_objects_status[$card['obj_id']]) && ! empty($card['completed']));
            $course_h1        = static::getPageH1($obj_id);
            $tabs[] = [
                "id"              => $root_course['ref_id'],
                "ref_id"          => $root_course['ref_id'],
                "obj_id"          => $obj_id,
                "title"           => $course_h1 !== "" ? $course_h1 : $root_course["title"],
                "permalink"       => $permalink,
                "current_page"    => false,
                "order"           => -1,
                "root"            => false,
                "parent_id"       => $root_course['ref_id'],
                "cards"           => count($course_cards),
                "cards_mandatory" => count($course_mandatory),
                "cards_completed" => count($course_completed),
                "completed"       => count($course_completed) === count($course_cards),
                "show_anchors"    => true,
                "childs"          => [],
                "locked"          => false,
            ];
        }
            
        $access = $DIC->access();
        $childs = $tree->getChilds($ref_id);
        if ($check_access) {
            static::preloadAccessData($childs);
        }

        // cards of the folders/groups listed below (same conditions as the loop)
        static::preloadCardsOnPages(array_map(
            fn($child) => (int) $child['obj_id'],
            array_filter($childs, fn($child) => in_array($child["type"], ["fold", "grp"])
                && (! $check_access || $access->checkAccess('visible', '', (int) $child['ref_id']))
                && ! empty($child['obj_id']) && ! \ilObject::lookupOfflineStatus((int) $child['obj_id']))
        ));

        $container_sorting = \ilContainerSorting::_getInstance($obj_id);
        $sorting_settings  = $container_sorting->getSortingSettings();
        $sorting_settings->setSortMode(ilContainer::SORT_MANUAL);
        $sorted = $container_sorting->sortItems(['lsitems' => $childs]);
        $childs = $sorted['lsitems'];

        if (count($childs) > 0) {
            foreach ($childs as $index => $tab) {
                if (! in_array($tab["type"], ["fold", "grp"])) {
                    continue;
                }
                
                // only what the user may see; like ILIAS, an object that is visible but
                // not accessible yet (preconditions, availability period) is listed
                // without a link, and its mandatory cards stay in the course progress
                if ($check_access && ! $access->checkAccess('visible', '', (int) $tab['ref_id'])) {
                    continue;
                }
                $can_read = $check_access && $access->checkAccess('read', '', (int) $tab['ref_id']);

                $obj_id = (int) $tab['obj_id'];
                if (empty($obj_id) || \ilObject::lookupOfflineStatus($obj_id)) {
                    // object is offline - do not display
                    continue;
                }

                $permalink = "";
                if ($can_read) {
                    $ctrl->setParameterByClass("ilrepositorygui", "ref_id", $tab['ref_id']);
                    $permalink = $ctrl->getLinkTargetByClass("ilrepositorygui", "");
                }
                
                $cards           = static::getCardsOnPage($obj_id);
                $cards_completed = array_filter($cards, fn($card) => isset($mandatory_objects_status[$card['obj_id']]) && ! empty($card['completed']));
                $cards_mandatory = array_filter($cards, fn($card) => isset($mandatory_objects_status[$card['obj_id']]));
                $is_completed    = count($cards_completed) === count($cards);
                $title           = $obj_id != $root_course['obj_id'] ? (string) $tab['title'] : static::getH1($obj_id, $root_course["title"]);

                $childs = [];
                if ($root_course['ref_id'] !== $tab['ref_id']) {
                    $childs = static::getChildArray($tab['ref_id'], $current_ref_id, $can_read);
                }

                $tabs[] = [
                    "id"              => $tab['ref_id'],
                    "ref_id"          => $tab['ref_id'],
                    "obj_id"          => $obj_id,
                    "title"           => $title,
                    "permalink"       => $permalink,
                    "current_page"    => false,
                    "order"           => $tab['position'],
                    "root"            => false,
                    "parent_id"       => $tab['parent'],
                    "cards"           => count($cards),
                    "cards_mandatory" => count($cards_mandatory),
                    "cards_completed" => count($cards_completed),
                    "completed"       => $is_completed,
                    "show_anchors"    => count($childs) == 0 && $tab['parent'] == $root_course['ref_id'],
                    "childs"          => $childs,
                    "locked"          => ! $can_read,
                ];
            }
        }

        usort($tabs, fn($a, $b) => $a["order"] - $b["order"]);

        return $tabs;
    }

    /**
     * Preloads, in a few queries, what the access checks of the folders and groups
     * of a level need (like ilObjectListGUIPreloader does for a container list).
     */
    protected static function preloadAccessData($childs)
    {
        global $DIC;

        $ref_ids = $obj_ids_by_type = $ref_ids_by_type = [];
        foreach ($childs as $child) {
            if (in_array($child["type"], ["fold", "grp"])) {
                $ref_ids[] = (int) $child['ref_id'];
                $obj_ids_by_type[$child["type"]][] = (int) $child['obj_id'];
                $ref_ids_by_type[$child["type"]][] = (int) $child['ref_id'];
            }
        }
        if (count($ref_ids) === 0) {
            return;
        }

        try {
            foreach ($obj_ids_by_type as $type => $obj_ids) {
                \ilConditionHandler::preloadPersistedConditionsForTargetRecords($type, $obj_ids);
                $class = $type === "grp" ? \ilObjGroupAccess::class : \ilObjFolderAccess::class;
                $class::_preloadData($obj_ids, $ref_ids_by_type[$type]);
            }
            $DIC->repositoryTree()->preloadDeleted($ref_ids);
            $DIC->repositoryTree()->preloadDepthParent($ref_ids);
            $DIC['ilObjDataCache']->preloadReferenceCache($ref_ids);
            $DIC->rbac()->system()->preloadRbacPaCache($ref_ids, (int) $DIC->user()->getId());
            \ilObjectActivation::preloadData($ref_ids);
        } catch (\Throwable $e) {
            // only an optimisation: the access checks work without it
            error_log('[DciSkin] preloadAccessData() failed: ' . $e->getMessage());
        }
    }

    /**
     * Page contents of the folders/groups of a level read in one query, then the
     * objects and the learning progress of all their cards in one query each,
     * instead of doing it page by page in getCardsOnPage(). Same results: a page
     * whose choice by getPageContent() would not be certain (several rows with the
     * same rendered_time) is left to the per-page queries.
     */
    protected static function preloadCardsOnPages(array $obj_ids)
    {
        $obj_ids = array_values(array_filter(
            array_unique(array_map('intval', $obj_ids)),
            fn($obj_id) => $obj_id > 0
                && ! array_key_exists($obj_id, static::$page_contents)
                && ! dciSkin_cache::is_valid(dciSkin_cache::get('dciSkin_tabs::getCardsOnPage', $obj_id))
        ));
        if (count($obj_ids) === 0) {
            return;
        }

        global $DIC;
        $db = $DIC->database();

        try {
            $current_language = $DIC->language()->getContentLanguage();
            $rows = [];
            $res = $db->query(
                "SELECT page_id, lang, content, rendered_time FROM page_object WHERE active = " . $db->quote(1, 'integer')
                . " AND " . $db->in('page_id', $obj_ids, false, 'integer')
            );
            while ($row = $db->fetchAssoc($res)) {
                $rows[(int) $row['page_id']][] = $row;
            }

            $card_refs = [];
            foreach ($obj_ids as $obj_id) {
                $page_rows = $rows[$obj_id] ?? [];
                // as "... AND lang = <current> ORDER BY rendered_time DESC LIMIT 1", then without the language
                $content = static::latestContent(array_filter($page_rows, fn($row) => $row['lang'] === $current_language));
                if ($content !== false && empty($content)) {
                    $content = static::latestContent($page_rows);
                }
                if ($content === false) {
                    continue;
                }
                static::$page_contents[$obj_id] = $content;
                $card_refs = array_merge($card_refs, array_column(static::parseCards($content), 'ref_id'));
            }

            if (count($card_refs) === 0) {
                return;
            }
            $DIC['ilObjDataCache']->preloadReferenceCache(array_values(array_unique($card_refs)));
            foreach ($card_refs as $ref_id) {
                static::$preloaded_refs[(int) $ref_id] = true;
            }
            $card_objs = [];
            foreach (array_unique($card_refs) as $ref_id) {
                $card_obj_id = (int) \ilObject::_lookupObjId($ref_id);
                if (! empty($card_obj_id) && in_array(\ilObject::_lookupType($card_obj_id), ["lm", "sahs", "file", "htlm", "tst", "exc", "crs"])) {
                    $card_objs[] = $card_obj_id;
                }
            }
            // memorised per request by lookup_completed(), read again by getCardsOnPage()
            \dciCourse::lookup_completed($card_objs, (int) $DIC->user()->getId());
        } catch (\Throwable $e) {
            // only an optimisation: getCardsOnPage() works without it
            error_log('[DciSkin] preloadCardsOnPages() failed: ' . $e->getMessage());
        }
    }

    /** page contents read by preloadCardsOnPages(), by page id (null: no page) */
    protected static array $page_contents = [];

    /** card references already in the object data cache */
    protected static array $preloaded_refs = [];

    /**
     * Content of the row "ORDER BY rendered_time DESC LIMIT 1" would return; null
     * without rows, false when several rows share the latest rendered_time (the
     * database would pick one of them).
     */
    protected static function latestContent(array $rows)
    {
        if (count($rows) === 0) {
            return null;
        }
        // NULL rendered_time comes last in a descending order
        usort($rows, fn($a, $b) => strcmp((string) $b['rendered_time'], (string) $a['rendered_time']));
        $rows = array_values($rows);
        if (count($rows) > 1 && (string) $rows[0]['rendered_time'] === (string) $rows[1]['rendered_time']) {
            return false;
        }
        return $rows[0]['content'];
    }

    /**
     * Page of a folder/group: current language first, then any language, latest first.
     */
    protected static function getPageContent($obj_id)
    {
        if (array_key_exists((int) $obj_id, static::$page_contents)) {
            return static::$page_contents[(int) $obj_id];
        }

        global $DIC;
        $db = $DIC->database();

        $current_language = $DIC->language()->getContentLanguage();
        $sql = "SELECT content, rendered_time FROM page_object WHERE page_id = %s AND active = %s AND lang = %s ORDER BY rendered_time DESC LIMIT 1";
        $res = $db->queryF(
            $sql,
            ['integer', 'integer', 'string'],
            [$obj_id, 1, $current_language]
        );
        $page_content = $db->fetchAssoc($res)["content"] ?? null;

        if (empty($page_content)) {
            $sql = "SELECT content, rendered_time FROM page_object WHERE page_id = %s AND active = %s ORDER BY rendered_time DESC LIMIT 1";
            $res = $db->queryF(
                $sql,
                ['integer', 'integer', 'string'],
                [$obj_id, 1, $current_language]
            );
            $page_content = $db->fetchAssoc($res)["content"] ?? null;
        }

        return $page_content;
    }

    /**
     * ref_id of the Card components of a page, in their order.
     */
    protected static function parseCards($page_content)
    {
        $ids = [];
        if (empty($page_content)) {
            return $ids;
        }

        $dom            = new DomDocument();
        $dom->version   = "1.0";
        $dom->encoding  = "utf-8";
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadXML($page_content);
        libxml_use_internal_errors($internalErrors);

        $finder = new DOMXPath($dom);
        foreach ($finder->query('//Plugged[contains(@PluginName, "Card")]') as $card) {
            $property_ref_id = $finder->query('./PluggedProperty[contains(@Name, "ref_id")]', $card)[0];
            $ids[]           = ["ref_id" => (int) $property_ref_id->textContent];
        }

        return $ids;
    }

    public static function getCardsOnPage($obj_id)
    {
        $from_cache = dciSkin_cache::get('dciSkin_tabs::getCardsOnPage', $obj_id);
        if (dciSkin_cache::is_valid($from_cache)) {
            return $from_cache;
        }

        global $DIC;
        $user = $DIC->user();
        $ids  = [];

        $page_content = static::getPageContent($obj_id);

        if (empty($page_content)) {
            dciSkin_cache::add('dciSkin_tabs::getCardsOnPage', $ids, $obj_id);
            return $ids;
        }

        $ids = static::parseCards($page_content);

        // object ids and types from the object data cache, in one query
        $to_preload = array_filter(array_column($ids, 'ref_id'), fn($ref_id) => ! isset(static::$preloaded_refs[(int) $ref_id]));
        if (count($to_preload) > 0) {
            $DIC['ilObjDataCache']->preloadReferenceCache(array_values($to_preload));
        }

        foreach ($ids as $i => $id) {
            $card_obj_id = (int) \ilObject::_lookupObjId($id['ref_id']);
            if (empty($card_obj_id)) {
                unset($ids[$i]);
                continue;
            }
            $card_type = \ilObject::_lookupType($card_obj_id);

            // filter only allowed item types
            if (! in_array($card_type, ["lm", "sahs", "file", "htlm", "tst", "exc", "crs"])) {
                unset($ids[$i]);
                continue;
            }

            $ids[$i]['type']   = $card_type;
            $ids[$i]['obj_id'] = $card_obj_id;
        }

        // learning progress of all the cards of the page at once
        $completed = \dciCourse::lookup_completed(array_column($ids, 'obj_id'), (int) $user->getId());
        foreach ($ids as $i => $id) {
            $ids[$i]['completed'] = $completed[$id['obj_id']] ?? false;
        }

        dciSkin_cache::add('dciSkin_tabs::getCardsOnPage', $ids, $obj_id);

        return $ids;
    }

    /**
     * Text of the first H1 that is a direct child of the page ("" when there is none)
     */
    public static function getPageH1($obj_id)
    {
        $page_content = static::getPageContent($obj_id);
        if (empty($page_content)) {
            return "";
        }

        $dom            = new DomDocument();
        $dom->version   = "1.0";
        $dom->encoding  = "utf-8";
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadXML($page_content);
        libxml_use_internal_errors($internalErrors);

        $finder = new DOMXPath($dom);
        $h1     = $finder->query('/PageObject/PageContent/Paragraph[@Characteristic="Headline1"]')[0] ?? null;

        return $h1 ? trim($h1->textContent) : "";
    }

    public static function getH1($obj_id, $fallback)
    {
        $from_cache = dciSkin_cache::get('dciSkin_tabs::getH1', $obj_id);
        if (dciSkin_cache::is_valid($from_cache)) {
            return $from_cache;
        }

        global $DIC;
        $db   = $DIC->database();
        $user = $DIC->user();

        $current_language = $DIC->language()->getContentLanguage();
        $sql              = "SELECT DISTINCT content FROM page_object WHERE parent_id = %s AND active = %s AND lang = %s ORDER BY rendered_time DESC LIMIT 1";
        $res              = $db->queryF(
            $sql,
            ['integer', 'integer', 'string'],
            [$obj_id, 1, $current_language]
        );
        $page_content = $db->fetchAssoc($res)["content"] ?? null;
        if (empty($page_content)) {
            $sql = "SELECT DISTINCT content FROM page_object WHERE parent_id = %s AND active = %s AND lang = %s ORDER BY rendered_time DESC LIMIT 1";
            $res = $db->queryF(
                $sql,
                ['integer', 'integer', 'string'],
                [$obj_id, 1, "-"]
            );
            $page_content = $db->fetchAssoc($res)["content"] ?? null;
            if (empty($page_content)) {
                /* pure page content, not LP-dependent - safe to cache for a long time */
                dciSkin_cache::add('dciSkin_tabs::getH1', "", $obj_id, false, 604800);
                return "";
            }
        }

        $dom            = new DomDocument();
        $dom->version   = "1.0";
        $dom->encoding  = "utf-8";
        $internalErrors = libxml_use_internal_errors(true);
        $dom->loadXML($page_content);
        libxml_use_internal_errors($internalErrors);

        $finder   = new DOMXPath($dom);
        $first_h1 = $finder->query('//Paragraph[contains(@Characteristic, "Headline1")]')[0];
        if (! empty($first_h1)) {
            dciSkin_cache::add('dciSkin_tabs::getH1', $first_h1->textContent, $obj_id, false, 604800);
            return $first_h1->textContent;
        }

        return $fallback;
    }

}
