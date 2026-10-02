<?php
require_once __DIR__ . "/../inc/accordion.php";
require_once __DIR__ . "/../inc/course.php";
require_once __DIR__ . "/../inc/footer.php";
require_once __DIR__ . "/../inc/layout.php";
require_once __DIR__ . "/../inc/tabs.php";
require_once __DIR__ . "/../inc/menu.php";
require_once __DIR__ . "/../inc/cache.php";
require_once __DIR__ . "/../inc/inbox.php";

/**
 * Class ilDciSkinUIHookGUI
 * @author            Kalamun <rp@kalamun.net>
 * @version $Id$
 * @ingroup ServicesUIComponent
 * @ilCtrl_isCalledBy ilDciSkinUIHookGUI: ilUIPluginRouterGUI, ilAdministrationGUI, ilRepositoryGUI
 */

class ilDciSkinUIHookGUI extends ilUIHookPluginGUI
{
    protected $user;
    protected $ctrl;

    protected $is_dci_skin = false;
    protected $is_admin = false;
    protected $is_tutor = false;
    protected $is_initialized = false;

    public function __construct()
    {
        if ($this->is_initialized == true) {
            return;
        }

        // === Protection 1: wrap cache ===
        try {
            dciSkin_cache::on_loading_page();
        } catch (\Throwable $e) {
            error_log('[DciSkin] cache::on_loading_page() failed: ' . $e->getMessage());
        }

        /* Prevent any modification to users not using the DCI Skin */
        try {
            $this->is_dci_skin = ilStyleDefinition::getCurrentSkin() === 'dci';
        } catch (\Throwable $e) {
            $this->is_dci_skin = false;
        }

        if (! $this->is_dci_skin) {
            return;
        }

        // === Protection 2: check DIC stsatus before any access ===
        global $DIC;
        if (! isset($DIC) || ! ($DIC instanceof \ILIAS\DI\Container)) {
            return;
        }

        if (! isset($DIC['ilUser'])) {
            return;
        }

        if (! isset($DIC['ilCtrl'])) {
            return;
        }

        try {
            $this->user = $DIC->user();
            $this->ctrl = $DIC->ctrl();

            $user_id = (int) $this->user->getId();
            if ($user_id <= 0 || $user_id === ANONYMOUS_USER_ID) {
                // Anonymous users: we keep dci skin enabled for the public functions
                $this->is_initialized = true;
                return;
            }

            // === Protection 3: wrap RBAC in try/catch ===
            if (! isset($DIC['rbacreview'])) {
                $this->is_initialized = true;
                return;
            }

            $rbac_review = $DIC->rbac()->review();
            $global_roles_of_user = $rbac_review->assignedRoles($user_id);
            $global_roles = $rbac_review->getGlobalRoles();

            foreach ($global_roles as $role) {
                if (in_array($role, $global_roles_of_user)) {
                    try {
                        $role_obj = new ilObjRole($role);
                        $title = $role_obj->getTitle();
                        if ($title === "Administrator") {
                            $this->is_admin = true;
                        } elseif ($title === "Tutor") {
                            $this->is_tutor = true;
                        }
                    } catch (\Throwable $e) {
                        continue;
                    }
                }
            }

            $this->is_initialized = true;

        } catch (\Throwable $e) {
            error_log('[DciSkin] __construct error: ' . $e->getMessage());
            $this->is_initialized = false;
        }
    }

    /**
     * Modify HTML output of GUI elements.
     */
    public function getHTML(string $a_comp, string $a_part, array $a_par = []) : array
    {
        if (! $this->is_dci_skin) {
            return ["mode" => ilUIHookPluginGUI::KEEP, "html" => ""];
        }

        // Degradate if init failed
        if (! $this->is_initialized || $this->ctrl === null) {
            return ["mode" => ilUIHookPluginGUI::KEEP, "html" => ""];
        }

        try {
            global $tpl, $DIC;

            $homepage_url = $DIC['ilias']->getSetting("dci_homepage_url");

            $base_class = isset($_GET['baseClass']) ? strtolower((string) $_GET['baseClass']) : '';
            $cmd = isset($_GET['cmd']) ? strtolower((string) $_GET['cmd']) : '';

            if (strpos($homepage_url, "ildashboardgui") === false
                && $base_class === "ildashboardgui"
                && $cmd === "jumptoselecteditems") {
                header('Location: ' . $homepage_url);
                exit;
                }
                
            // Logout page : redirect to login if SAML or OIDC are not enabled
            if ($base_class == "ilstartupgui" && $cmd == "showlogout") {
                $saml_active = false;
                $oidc_active = false;

                try {
                    $saml_active = count(ilSamlIdp::getActiveIdpList()) > 0;
                } catch (\Throwable $e) {
                    error_log('[DciSkin] SAML active check failed: ' . $e->getMessage());
                }

                try {
                    $oidc_active = ilOpenIdConnectSettings::getInstance()->getActive();
                } catch (\Throwable $e) {
                    error_log('[DciSkin] OIDC active check failed: ' . $e->getMessage());
                }

                if (! $saml_active && ! $oidc_active) {
                    header('Location: /login.php?cmd=force_login');
                }
            }

            if (! $this->is_admin && ! $this->is_tutor && ! empty($a_par["html"]) && ! $this->ctrl->isAsynch()) {
                $html = $a_par["html"];

                if ($a_part == "template_show") {
                    // Each step is independently guarded so a failure in one (e.g.
                    // apply_custom_style()'s per-course lookups) can't roll back
                    // substitutions already made by an earlier step - losing e.g.
                    // {SKIN_URI} breaks the page's CSS/JS entirely, not just styling.
                    foreach ([
                        'apply_custom_placeholders' => fn($h) => dciSkin_layout::apply_custom_placeholders($h),
                        'apply_custom_style' => fn($h) => dciSkin_layout::apply_custom_style($h),
                        'apply_cover' => fn($h) => dciSkin_layout::apply_cover($h),
                        'apply_vendor_assets' => fn($h) => dciSkin_layout::apply_vendor_assets($h, $this->getPluginObject()->getRelativeDirectory()),
                    ] as $step => $fn) {
                        try {
                            $html = $fn($html);
                        } catch (\Throwable $e) {
                            error_log('[DciSkin] template_show step ' . $step . '() failed: ' . $e->getMessage());
                        }
                    }
                }

                /* login */
                if ($a_part == "template_add" && isset($a_par["tpl_id"])
                    && strpos($a_par["tpl_id"], "tpl.login.html") !== false) {
                    $html = dciSkin_layout::add_login_thumbnail($html);
                    $html = dciSkin_layout::apply_custom_placeholders($html);
                }

                /* menu */
                if ($a_part == "template_get" && isset($a_par["tpl_id"])
                    && $a_par["tpl_id"] == "components/ILIAS/UI/src/templates/default/MainControls/tpl.mainbar.html") {
                    $html = dciSkin_menu::apply_mainbar($html);
                }
                if ($a_part == "template_get" && isset($a_par["tpl_id"])
                    && $a_par["tpl_id"] == "components/ILIAS/UI/src/templates/default/MainControls/tpl.metabar.html") {
                    $html = dciSkin_menu::apply_metabar($html);
                }

                /* accordion */
                if ($a_part == "template_get" && isset($a_par["tpl_id"])
                    && $a_par["tpl_id"] == "components/ILIAS/COPage/tpl.page.html"
                    && (strpos($html, "ilc_va_icntr_AccordICntr") !== false || strpos($html, "ilc_va_icntr_VAccordICntr") !== false)) {
                    $html = dciSkin_accordion::apply($html);
                }

                /* remove cards default section */
                if ($a_part == "template_get" && isset($a_par["tpl_id"])
                    && $a_par["tpl_id"] == "components/ILIAS/Container/tpl.container_page.html"
                    && strpos($html, "ilContainerBlock") !== false) {
                    $html = dciSkin_layout::remove_default_cards($html);
                    $html = dciSkin_layout::cleanup_dead_code($html);
                }

                /* footer */
                if ($a_part == "template_get" && isset($a_par['tpl_id'])
                    && $a_par['tpl_id'] == "components/ILIAS/UI/src/templates/default/MainControls/tpl.footer.html") {
                    $html = dciSkin_footer::apply($html);
                }

                /* inbox */
                if ($a_part == "template_show"
                    && ($base_class === "ilmailgui"
                        || (isset($_GET['cmdClass']) && strtolower((string) $_GET['cmdClass']) == "ilmailfoldergui"))) {
                    $html = dciSkin_inbox::stylize_inbox_page($html);
                }
                
                if ($a_part == "template_load") {
                    // Each call is independently guarded: a failure building the
                    // course-menu sidebar (which does DB/XML work per child object)
                    // must not roll back the {SKIN_URI}/{BODY_CLASS}/etc. substitutions
                    // already applied by the first call - losing those breaks the
                    // page's CSS/JS entirely, not just the sidebar.
                    try {
                        $html = dciSkin_layout::apply_custom_placeholders($html);
                    } catch (\Throwable $e) {
                        error_log('[DciSkin] apply_custom_placeholders() failed: ' . $e->getMessage());
                    }
                    try {
                        $html = dciSkin_tabs::apply_custom_placeholders($html);
                    } catch (\Throwable $e) {
                        error_log('[DciSkin] dciSkin_tabs::apply_custom_placeholders() failed: ' . $e->getMessage());
                    }
                }

                return ["mode" => ilUIHookPluginGUI::REPLACE, "html" => $html];
            }

            return ["mode" => ilUIHookPluginGUI::KEEP, "html" => ""];

        } catch (\Throwable $e) {
            // Filet de sécurité final : on retourne KEEP pour ne pas casser la page
            error_log('[DciSkin] getHTML error in ' . $a_part . ': ' . $e->getMessage());
            return ["mode" => ilUIHookPluginGUI::KEEP, "html" => ""];
        }
    }

    /**
     * Modify GUI objects, before they generate output
     */
    public function modifyGUI(string $a_comp, string $a_part, array $a_par = []) : void
    {
        try {
            dciSkin_cache::after_loading_page();
        } catch (\Throwable $e) {
            error_log('[DciSkin] cache::after_loading_page() failed: ' . $e->getMessage());
        }
    }
}