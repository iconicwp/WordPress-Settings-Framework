<?php
/**
 * Plugin Name: WP Settings Framework Example
 * Description: An example of the WP Settings Framework in action.
 * Version: 1.6.0
 * Author: Gilbert Pellegrom
 * Author URI: http://dev7studios.com
 *
 * @package wpsf
 */

namespace WPSettingsFramework;

/**
 * WPSFTest Class.
 */
class WPSettingsFrameworkTest {
    /**
     * Plugin path.
     *
     * @var string
     */
    private string $plugin_path;

    /**
     * WordPress Settings Framework instance.
     *
     * @var WPSettingsFramework
     */
    private WPSettingsFramework $wpsf;

    /**
     * WPSFTest constructor.
     */
    public function __construct() {
        $this->plugin_path = plugin_dir_path(__FILE__);

        // Include and create a new WordPressSettingsFramework.
        require_once $this->plugin_path . 'wp-settings-framework.php';
        $this->wpsf = new WPSettingsFramework($this->plugin_path . 'settings/example-settings.php', 'my_example_settings');

        // Add admin menu.
        add_action('admin_menu', [$this, 'addSettingsPage'], 20);

        // Add an optional settings validation filter (recommended).
        add_filter($this->wpsf->getOptionGroup() . '_settings_validate', [&$this, 'validateSettings']);
    }

    /**
     * Add settings page.
     */
    public function addSettingsPage(): void {
        $this->wpsf->addSettingsPage(
            [
                'parent_slug' => 'woocommerce',
                'page_title' => esc_html__('Page Title', 'text-domain'),
                'menu_title' => esc_html__('menu Title', 'text-domain'),
                'capability' => 'manage_woocommerce',
            ]
        );
    }

    /**
     * Validate settings.
     *
     * @param mixed $input Input data.
     *
     * @return mixed $input
     */
    public function validateSettings(mixed $input): mixed {
        // Do your settings validation here
        // Same as $sanitize_callback from http://codex.wordpress.org/Function_Reference/register_setting.
        return $input;
    }
}
