<?php
/**
 * functions to handle course information
 */

class dciCourse
{

    /**
     * LEARNING PROGRESS
     */

    /* get mandatory objects to consider the course as completed */
    public static function get_mandatory_objects($course_obj_id)
    {
        $from_cache = dciSkin_cache::get('dciCourse::get_mandatory_objects', $course_obj_id);
        if (dciSkin_cache::is_valid($from_cache)) {
            return $from_cache;
        }

        global $DIC;
        $ilDB   = $DIC->database();
        $ilUser = $DIC->user();

        $objects = [];

        if (! ilLPObjSettings::_lookupDBMode($course_obj_id) || ilLPObjSettings::_lookupDBMode($course_obj_id) == ilLPObjSettings::LP_MODE_COLLECTION) {
            $sql    = "SELECT * FROM `ut_lp_collections` WHERE obj_id=" . $ilDB->quote($course_obj_id, "integer") . " AND active=1 AND lpmode=" . $ilDB->quote(ilLPObjSettings::LP_MODE_COLLECTION);
            $result = $ilDB->query($sql);

            $rows = $ilDB->fetchAll($result);
            if (count($rows) > 0) {
                // object ids from the object data cache, in one query (no full objects)
                $DIC['ilObjDataCache']->preloadReferenceCache(array_map('intval', array_column($rows, 'item_id')));
            }

            $with_lp = [];
            foreach ($rows as $row) {
                $obj_id = (int) ilObject::_lookupObjId((int) $row['item_id']);
                if (empty($obj_id) || ilObject::_lookupType($obj_id) === '') {
                    continue;
                }

                $obj_lp = ilObjectLP::getInstance($obj_id);
                $mode   = $obj_lp->getCurrentMode();
                if ($mode <= 6) {
                    $with_lp[] = $obj_id;
                }

                $objects[] = [
                    "ref_id"    => $row['item_id'],
                    "obj_id"    => $obj_id,
                    "completed" => false,
                ];
            }

            // learning progress of all the objects at once
            $completed = self::lookup_completed($with_lp, (int) $ilUser->getId());
            foreach ($objects as $i => $object) {
                if (isset($completed[$object['obj_id']])) {
                    $objects[$i]['completed'] = $completed[$object['obj_id']];
                }
            }
        }

        dciSkin_cache::add('dciCourse::get_mandatory_objects', $objects, $course_obj_id);

        return $objects;
    }

    /**
     * "Completed" learning progress status of the user for several objects, in
     * one query (same result as ilLPStatus::_hasUserCompleted()). Missing or
     * outdated statuses are computed by ILIAS, one by one, as before.
     * Memorised per request.
     * @return array<int, bool> obj_id => completed
     */
    public static function lookup_completed(array $obj_ids, int $user_id): array
    {
        static $memo = [];

        global $DIC;
        $ilDB = $DIC->database();

        $obj_ids = array_values(array_unique(array_map('intval', $obj_ids)));
        $result  = [];
        $missing = [];
        foreach ($obj_ids as $obj_id) {
            if (isset($memo[$user_id][$obj_id])) {
                $result[$obj_id] = $memo[$user_id][$obj_id];
            } else {
                $missing[] = $obj_id;
            }
        }

        if (count($missing) > 0) {
            $set = $ilDB->query(
                "SELECT obj_id, status FROM ut_lp_marks WHERE status_dirty = " . $ilDB->quote(0, "integer")
                . " AND usr_id = " . $ilDB->quote($user_id, "integer")
                . " AND " . $ilDB->in("obj_id", $missing, false, "integer")
            );
            while ($row = $ilDB->fetchAssoc($set)) {
                $result[(int) $row['obj_id']] = (int) $row['status'] === ilLPStatus::LP_STATUS_COMPLETED_NUM;
            }
            foreach ($missing as $obj_id) {
                if (! isset($result[$obj_id])) {
                    // no status yet, or outdated: let ILIAS compute it
                    $result[$obj_id] = ilLPStatus::_hasUserCompleted($obj_id, $user_id);
                }
                $memo[$user_id][$obj_id] = $result[$obj_id];
            }
        }

        return $result;
    }

    /* return true if the given object is mandatory to consider the course as completed */
    public static function object_is_mandatory($ref_id, $course_obj_id)
    {
        global $DIC;
        $ilDB   = $DIC->database();
        $sql    = "SELECT * FROM `ut_lp_collections` WHERE obj_id=" . $ilDB->quote($course_obj_id, "integer") . " AND item_id=" . $ilDB->quote($ref_id, "integer") . " AND active=1 AND lpmode=" . $ilDB->quote(ilLPObjSettings::LP_MODE_COLLECTION) . " LIMIT 1";
        $result = $ilDB->query($sql);
        return $ilDB->numRows($result) > 0;
    }

    public static function update_mandatory_object($course_obj_id, $ref_id, $mandatory)
    {
        global $DIC;
        $ilDB = $DIC->database();

        if ($mandatory) {
            $sql    = "SELECT * FROM `ut_lp_settings` WHERE obj_id=" . $ilDB->quote($course_obj_id, "integer") . " AND obj_type='crs' LIMIT 1";
            $result = $ilDB->query($sql);

            if ($ilDB->numRows($result) == 0) {
                $sql = "INSERT INTO `ut_lp_settings` (obj_id, obj_type, u_mode, visits) "
                . " VALUES(" . $ilDB->quote($course_obj_id, "integer") . ", 'crs', " . $ilDB->quote(ilLPObjSettings::LP_MODE_COLLECTION) . ", 0)";
                $result = $ilDB->query($sql);
            } else {
                $sql = "UPDATE `ut_lp_settings` SET u_mode=" . $ilDB->quote(ilLPObjSettings::LP_MODE_COLLECTION) . " WHERE "
                . "obj_id=" . $ilDB->quote($course_obj_id, "integer") . " AND obj_type='crs' LIMIT 1";
                $result = $ilDB->query($sql);
            }
        }

        $sql    = "SELECT * FROM `ut_lp_collections` WHERE obj_id=" . $ilDB->quote($course_obj_id, "integer") . " AND item_id=" . $ilDB->quote($ref_id, "integer") . " LIMIT 1";
        $result = $ilDB->query($sql);

        if ($mandatory) {
            if ($ilDB->numRows($result) == 0) {
                $sql = "INSERT INTO `ut_lp_collections` (obj_id, item_id, grouping_id, num_obligatory, active, lpmode) "
                . " VALUES(" . $ilDB->quote($course_obj_id, "integer") . ", " . $ilDB->quote($ref_id, "integer") . ", 0, 0, 1," . $ilDB->quote(ilLPObjSettings::LP_MODE_COLLECTION) . ")";
                $result = $ilDB->query($sql);
            } else {
                $sql = "UPDATE `ut_lp_collections` SET active=1, lpmode=" . $ilDB->quote(ilLPObjSettings::LP_MODE_COLLECTION) . " WHERE "
                . "obj_id=" . $ilDB->quote($course_obj_id, "integer") . " AND item_id=" . $ilDB->quote($ref_id, "integer") . " LIMIT 1";
                $result = $ilDB->query($sql);
            }
        } else {
            $sql    = "DELETE FROM `ut_lp_collections` WHERE obj_id=" . $ilDB->quote($course_obj_id, "integer") . " AND item_id=" . $ilDB->quote($ref_id, "integer") . " LIMIT 1";
            $result = $ilDB->query($sql);
        }
    }

    /* return progress informations for the given object */
    public static function get_obj_progress($obj_id, $user_id)
    {
        global $DIC;
        $ilDB = $DIC->database();

        $sql = "SELECT * FROM cp_node as a JOIN cmi_node as b ON a.cp_node_id = b.cp_node_id WHERE a.slm_id = " . $ilDB->quote($obj_id, "integer") . " AND b.user_id = " . $ilDB->quote($user_id, "integer") . "";
        $res = $ilDB->query($sql);

        $output = [];
        while ($entry = $res->fetch(ilDBConstants::FETCHMODE_OBJECT)) {
            $output[] = $entry;
        }
        return $output;
    }

}
