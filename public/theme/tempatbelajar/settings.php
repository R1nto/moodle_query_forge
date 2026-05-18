<?php
defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {

    // Primary colour
    $name        = 'theme_tempatbelajar/primarycolor';
    $title       = get_string('primarycolor', 'theme_tempatbelajar');
    $description = get_string('primarycolordesc', 'theme_tempatbelajar');
    $default     = '#1A3A5C';
    $setting     = new admin_setting_configcolourpicker($name, $title, $description, $default);
    $setting->set_updatedcallback('theme_reset_all_caches');
    $settings->add($setting);

    // Accent colour
    $name        = 'theme_tempatbelajar/accentcolor';
    $title       = get_string('accentcolor', 'theme_tempatbelajar');
    $description = get_string('accentcolordesc', 'theme_tempatbelajar');
    $default     = '#5C7CFA';
    $setting     = new admin_setting_configcolourpicker($name, $title, $description, $default);
    $setting->set_updatedcallback('theme_reset_all_caches');
    $settings->add($setting);

    // Site slogan
    $name        = 'theme_tempatbelajar/siteslogan';
    $title       = get_string('siteslogan', 'theme_tempatbelajar');
    $description = get_string('sitelogandesc', 'theme_tempatbelajar');
    $default     = 'Platform pembelajaran modern untuk generasi masa depan 🚀';
    $setting     = new admin_setting_configtext($name, $title, $description, $default);
    $setting->set_updatedcallback('theme_reset_all_caches');
    $settings->add($setting);
}
