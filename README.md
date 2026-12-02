# ILIAS DCI-skin Plugin

This plugin for ILIAS LMS (ilias.de) need to be used with the DCI-skin to add him custom features.
This plugin is developed by Kalamun (https://kalamun.net).

## Installation

### Install the DCI-skin Plugin
Start at your ILIAS root directory
```bash
mkdir -p Customizing/global/plugins/Services/UIComponent/UserInterfaceHook
cd Customizing/global/plugins/Services/UIComponent/UserInterfaceHook
git clone https://github.com/kalamun/ILIAS-dci-skin-plugin.git DciSkin
```
Update and activate the plugin in the ILIAS Plugin Administration

### Requirements
* ILIAS 11.x (branch `ilias11`; ILIAS 10 is supported by branch `v10`)
* PHP 8.3 / 8.4
* The DCI skin (`public/Customizing/skin/dci`), ILIAS 11 version

### ILIAS 11 compatibility
* `plugin.php` now targets ILIAS 11.0.0 - 11.999 (plugin version 0.2.0).
* The UI hook parts used by the plugin (`template_load`, `template_get`, `template_add`,
  `template_show`) and the template identifiers they receive are unchanged in ILIAS 11:
  * `components/ILIAS/UI/src/templates/default/MainControls/tpl.mainbar.html`, `tpl.metabar.html`, `tpl.footer.html` (`template_get`)
  * `components/ILIAS/COPage/tpl.page.html`, `components/ILIAS/Container/tpl.container_page.html` (`template_get`)
  * `components/ILIAS/Init/tpl.login.html` (`template_add`)
  * `template_show` is fired by `ilGlobalTemplate` and by the standard page (`PageContentGUI`, empty `tpl_id`).
* All core APIs used by `inc/*.php` (learning progress, learning objectives, container sorting,
  content style lookup, global cache `ILIASCacheContainerRequest`, SAML/OIDC settings) were checked
  against ILIAS 11.5 and need no change.
* PHP 8.3 fixes: no more warnings/deprecations on missing `ref_id`/`cmd`/`set_language` parameters or an
  empty homepage setting; `dciSkin_menu::parseObjectives()`/`parseLOUserResults()` are now static
  (they were called statically, which is a fatal error on PHP 8 for courses in objective view).
* Public class names and signatures used by the Card, Notifications and TrainingDashboard plugins
  (`dciSkin_tabs`, `dciSkin_menu`, `dciSkin_cache`, `dciSkin_layout`, `dciCourse`, ...) are unchanged.
* Note for the skin: ILIAS 11 only looks for overridden UI templates in
  `skin/<skin>/[<style>/]components/ILIAS/UI/<Component>/tpl.*.html` (the `UI/...` folders accepted by ILIAS 10
  are no longer searched). The skin must provide its mainbar/metabar/footer/standardpage overrides there,
  otherwise the placeholders handled by this plugin (`{BODY_CLASS}`, `{SKIN_URI}`, `{DCI_COURSE_MENU}`,
  `#COURSES_URI#`, ...) never appear in the page.

### Support
* Bug reports and feature requests: open a ticket in https://github.com/kalamun/ilias-jitsi/issues

## Changelog

### 0.2.1 (code review, batches 1 to 4)
Security (XSS):
* SEC-SKP-01 / SEC-SKN-002: content style values written into the `<style>` block are checked against an
  allow-list of simple CSS values (colours, lengths, keywords, `rgb()`/`calc()`...); anything else is ignored.
  The style is only taken from a course the user can read.
* SEC-SKP-04 / SEC-SKN-003: titles and links of the course menu are escaped.
* SEC-SKP-05 / SEC-SKN-008: language selector links rebuilt from the query parameters and escaped;
  `{DCI_HOMEPAGE_URL}` escaped, only http(s) URLs or paths relative to ILIAS are used.
* SEC-SKP-09 / SEC-SKN-007: `[USER_NAME]` is escaped.

Performance:
* PERF-03: the UI hook state (skin, roles) is computed once per request (ILIAS creates one hook instance per template).
* PERF-04: placeholders only processed in templates that contain them; language selector, body class and
  root course memorised per request.
* PERF-05: `dciSkin_menu::getCoursesOfUser()` no longer loads full course objects nor calls `ilTrQuery`
  (LP status and objectives were never used); one `getCoursesOfUser()` call per main bar.
* PERF-07: course menu without full objects, LP statuses of a page's cards read in one query
  (`dciCourse::lookup_completed()`), access data preloaded per level.
* PERF-08: offline status looked up with the obj_id (a folder could disappear from the menu).
* PERF-01 / PERF-09: the configuration warns when ILIAS's global cache is not persistent (no APCu/Memcached),
  in which case the DciSkin cache has no effect; per-request memory in `dciSkin_cache`; the current page is no
  longer stored in the cached course menu; `getCoursesOfUser` key includes the user and the path option;
  `?reloadCard=` refreshes all progress entries for the whole request.

Access control / CSRF:
* SEC-SKP-02 / SEC-SKP-03: the course menu only lists folders and groups with "visible" permission, and only
  for a course the user can read (`ref_id` taken from the URL).
  REL-01: as in ILIAS, a folder or group that is visible but not accessible yet (preconditions, availability
  period) is listed without a link (`is-locked` class); its content is not listed, but its mandatory cards
  still count in the course progress.
* SEC-SKP-06 / SEC-SKN-006: `set_language` only accepts installed languages, requires a session token
  (`dci_lang_token`), uses `writePref()`, never for the anonymous user, and no longer loops. Anonymous visitors
  (login page) switch the language with ILIAS's own `lang` parameter.
* SEC-SKP-07: configuration writes only through the form POST (ilCtrl CSRF token) and with write permission;
  the homepage URL is validated.
* SEC-SKP-10: the useless `@ilCtrl_isCalledBy` annotation of the UI hook was removed (rebuild the ilCtrl structure).

Bugs:
* CON-01: layout placeholders (`{BODY_CLASS}`, `{SKIN_URI}`, `{DCI_HOMEPAGE_URL}`, `{LANGUAGE_SELECTOR}`,
  `{DCI_COURSE_MENU}`) are resolved for every user of the skin, administrators and tutors included; content
  transformations remain reserved to the other roles.
* CON-09: main bar sub-menu titles added as text nodes (titles containing `&` were empty).
* CON-10: administrators detected by the system role (`SYSTEM_ROLE_ID`). The global role titled exactly
  "Tutor" is still detected by its title: ILIAS has no standard tutor role and no reliable alternative.
* CON-12: no more absolute paths (`./Customizing/...`, `ilias.php`, ILIAS_HTTP_PATH through ilCtrl).
* CON-13: redirections through `ilCtrl::redirectToURL()` (homepage, logout, language), which ends the request.

Review follow-up:
* REL-01: see SEC-SKP-02 above (visible but locked folders listed without a link, still counted in the progress).
* REL-05: `getCoursesOfUser()` preloads the course activation data it reads (`ilObjectActivation::preloadData()`)
  instead of `ilObjCourseAccess::_preloadData()` (waiting list, certificates, bookings: never used).
* REL-07: the homepage redirection compares the URL with `ildashboardgui` case-insensitively (no redirection
  loop when the homepage URL is `ilias.php?baseClass=ilDashboardGUI&cmd=jumpToSelectedItems`).
