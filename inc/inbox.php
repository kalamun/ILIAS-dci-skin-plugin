<?php
/** Generic layout functions */
require_once __DIR__ . '/tabs.php';

class dciSkin_inbox
{
  public static function stylize_inbox_page($html)
  {
    global $DIC;

    $dom = new DomDocument();
    $internalErrors = libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_use_internal_errors($internalErrors);
    $finder = new DomXPath($dom);

    // remove nav tabs
    $navtabs_container = $finder->query('//ul[contains(@class, "nav-tabs")]')->item(0);
    if ($navtabs_container !== null) {
      $navtabs_container->parentNode->removeChild($navtabs_container);
    }

    // remove filters
    $filters_container = $finder->query('//div[contains(@class, "il-filter")]')->item(0);
    if ($filters_container !== null) {
      $filters_container->parentNode->removeChild($filters_container);
    }

    // remove view controls
    $viewcontrols_container = $finder->query('//div[contains(@class, "viewcontrols")]')->item(0);
    if ($viewcontrols_container !== null) {
      $viewcontrols_container->parentNode->removeChild($viewcontrols_container);
    }
    
    // remove bulk actions
    $bulk_actions_container = $finder->query('//td[contains(@class, "c-table-data__cell c-table-data__cell--multiaction")]')->item(0);
    if ($bulk_actions_container !== null) {
      $bulk_actions_container->parentNode->removeChild($bulk_actions_container);
    }

    /* inbox table */
    // remove header
    $table_header_container = $finder->query('//tr[contains(@class, "c-table-data__header")]')->item(0);
    if ($table_header_container !== null) {
      $table_header_container->parentNode->removeChild($table_header_container);
    }
    // remove labels
    $table_labels = $finder->query('//span[contains(@class, "c-table-data__cell__col-title")]');
    foreach ($table_labels as $table_label) {
      $table_label->parentNode->removeChild($table_label);
    }
    // remove first column
    $firstcolumn_td_nodes = $finder->query('//tr[contains(@class, "c-table-data__row")]/td[1]');
    foreach ($firstcolumn_td_nodes as $firstcolumn_td_container) {
      $firstcolumn_td_container->parentNode->removeChild($firstcolumn_td_container);
    }

    $html = str_replace('<?xml encoding="utf-8" ?>', '', $dom->saveHTML());
    $html = preg_replace('/<!DOCTYPE[^>]*>/i', '', $html);
    $html = str_replace('<html><body>', '', $html);
    $html = str_replace('</body></html>', '', $html);

    // replace converted <center> tag, since is commonly used by DCI
    $html = str_replace('&lt;center&gt;', '<center>', $html);
    $html = str_replace('&lt;/center&gt;', '</center>', $html);

    return $html;
  }
}
