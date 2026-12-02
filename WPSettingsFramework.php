<?php
/**
 * WordPress Settings Framework
 *
 * @link    https://github.com/gilbitron/WordPress-Settings-Framework
 * @version 1.6.11
 *
 * @package wordpress-settings-framework
 */

namespace WPSettingsFramework;

use WP_Error;

if (!class_exists('WPSettingsFramework')) {
    /**
     * WordPressSettingsFramework class
     */
    class WPSettingsFramework {
        /**
         * Settings wrapper.
         *
         * @var array
         */
        private array $settings_wrapper;

        /**
         * Settings.
         *
         * @var array
         */
        private array $settings;

        /**
         * Tabs.
         *
         * @var array
         */
        private array $tabs;

        /**
         * Option group.
         *
         * @var string
         */
        private string $option_group;

        /**
         * Settings page.
         *
         * @var array
         */
        public array $settings_page = [];

        /**
         * Options path.
         *
         * @var string
         */
        private string $options_path;

        /**
         * Options URL.
         *
         * @var string
         */
        private string $options_url;

        /**
         * Setting defaults.
         *
         * @var array
         */
        protected array $setting_defaults = [
            'id' => 'default_field',
            'title' => 'Default Field',
            'desc' => '',
            'std' => '',
            'type' => 'text',
            'placeholder' => '',
            'choices' => [],
            'class' => '',
            'subfields' => [],
            'autocomplete' => '',
            'attributes' => [],
            'custom_args' => [],
        ];

        /**
         * WordPressSettingsFramework constructor.
         *
         * @param null|string $settings_file Path to a settings file, or null if you pass the option_group manually and construct your settings with a filter.
         * @param bool|string $option_group Option group name, usually a short slug.
         */
        public function __construct(?string $settings_file = null, bool|string $option_group = false) {
            $this->option_group = $option_group;

            if ($settings_file) {
                if (!is_file($settings_file)) {
                    return;
                }

                require_once $settings_file;

                if (!$this->option_group) {
                    $this->option_group = preg_replace('/[^a-z0-9]+/i', '', basename($settings_file, '.php'));
                }
            }

            if (empty($this->option_group)) {
                return;
            }

            $this->options_path = plugin_dir_path(__FILE__);
            $this->options_url = plugin_dir_url(__FILE__);

            $this->constructSettings();

            if (is_admin()) {
                global $pagenow;

                add_action('admin_init', [$this, 'adminInit']);
                add_action('wpsf_do_settings_sections_' . $this->option_group, [$this, 'doTablessSettingsSections']);

                if (filter_input(INPUT_GET, 'page') && filter_input(INPUT_GET, 'page') === $this->settings_page['slug']) {
                    if ('options-general.php' !== $pagenow) {
                        add_action('admin_notices', [$this, 'adminNotices']);
                    }
                    add_action('admin_enqueue_scripts', [$this, 'adminEnqueueScripts']);
                }

                if ($this->hasTabs()) {
                    add_action('wpsf_before_settings_' . $this->option_group, [$this, 'tabLinks']);

                    remove_action('wpsf_do_settings_sections_' . $this->option_group, [$this, 'doTablessSettingsSections']);
                    add_action('wpsf_do_settings_sections_' . $this->option_group, [$this, 'doTabbedSettingsSections']);
                }

                add_action('wp_ajax_wpsf_export_settings', [$this, 'exportSettings']);
                add_action('wp_ajax_wpsf_import_settings', [$this, 'importSettings']);
            }
        }

        /**
         * Constructs the settings for this instance
         *
         * @return \WP_Error|null
         */
        public function constructSettings(): ?WP_Error {
            /**
             * Filter: modify settings for a given option group.
             *
             * @filter wpsf_register_settings_<option_group>
             * @since 1.6.9
             */
            $this->settings_wrapper = apply_filters('wpsf_register_settings_' . $this->option_group, []);

            if (!is_array($this->settings_wrapper)) {
                return new WP_Error('broke', esc_html__('WPSF settings must be an array', 'wpsf'));
            }

            // If "sections" is set, this settings group probably has tabs.
            if (isset($this->settings_wrapper['sections'])) {
//                $this->tabs = (isset($this->settings_wrapper['tabs'])) ? $this->settings_wrapper['tabs'] : [];
                $this->tabs = $this->settings_wrapper['tabs'] ?? [];
                $this->settings = $this->settings_wrapper['sections'];
            // If not, it's probably just an array of settings.
            } else {
                $this->settings = $this->settings_wrapper;
            }

            $this->settings_page['slug'] = sprintf('%s-settings', str_replace('_', '-', $this->option_group));

            return null;
        }

        /**
         * Get the option group for this instance
         *
         * @return bool|string the "option_group"
         */
        public function getOptionGroup(): bool|string {
            return $this->option_group;
        }

        /**
         * Registers the internal WordPress settings
         */
        public function adminInit(): void {
            register_setting($this->option_group, $this->option_group . '_settings', [$this, 'settingsValidate']);
            $this->processSettings();
        }

        /**
         * Adds a settings page to the WordPress admin menu
         *
         * @param array $args Settings page arguments.
         * @return void
         */
        public function addSettingsPage(array $args): void {
            if (!$this->settings_page) {
                return;
            }

            $defaults = [
                'parent_slug' => false,
                'page_slug' => '',
                'page_title' => '',
                'menu_title' => '',
                'capability' => 'manage_options',
            ];

            $args = wp_parse_args($args, $defaults);

            $this->settings_page['title'] = $args['page_title'];
            $this->settings_page['capability'] = $args['capability'];

            if ($args['parent_slug']) {
                add_submenu_page(
                    $args['parent_slug'],
                    $this->settings_page['title'],
                    $args['menu_title'],
                    $args['capability'],
                    $this->settings_page['slug'],
                    [$this, 'settingsPageContent']
                );
            } else {
                add_menu_page(
                    $this->settings_page['title'],
                    $args['menu_title'],
                    $args['capability'],
                    $this->settings_page['slug'],
                    [$this, 'settingsPageContent'],
                    /**
                     * Filter: modify icon URL for a given option group.
                     *
                     * @filter wpsf_menu_icon_url_<option_group>
                     * @since 1.6.9
                     * @param string
                     */
                    apply_filters('wpsf_menu_icon_url_' . $this->option_group, ''),
                    /**
                     * Filter: modify menu position for a given option group.
                     *
                     * @filter wpsf_menu_position_<option_group>
                     * @since 1.6.9
                     * @param int|null
                     */
                    apply_filters('wpsf_menu_position_' . $this->option_group, null)
                );
            }
        }

        /**
         * Settings Page Content
         */
        public function settingsPageContent(): void {
            if (!current_user_can($this->settings_page['capability'])) {
                wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'wpsf'));
            }
            ?>
            <div class="wpsf-settings wpsf-settings--<?php
            echo esc_attr($this->option_group); ?>">
                <?php
                $this->settingsHeader(); ?>
                <div class="wpsf-settings__content">
                    <?php
                    $this->settings(); ?>
                </div>
            </div>
            <?php
        }

        /**
         * Settings Header.
         */
        public function settingsHeader(): void {
            ?>
            <div class="wpsf-settings__header">
                <h2>
                    <?php
                    global $allowedposttags;
                    $protocols = wp_allowed_protocols();
                    $protocols[] = 'data';

                    echo wp_kses(
                    /**
                     * Filter: modify title for a given option group.
                     *
                     * @filter wpsf_title_<option_group>
                     * @since 1.6.9
                     * @param string $title Title for the group settings header.
                     */
                        apply_filters('wpsf_title_' . $this->option_group, $this->settings_page['title']),
                        $allowedposttags,
                        $protocols
                    );
                    ?>
                </h2>
                <?php
                /**
                 * Hook: execute a callback after the option group title.
                 *
                 * @hook wpsf_after_title_<option_group>
                 * @since 1.6.9
                 */
                do_action('wpsf_after_title_' . $this->option_group);
                ?>
            </div>
            <?php
        }

        /**
         * Displays any errors from the WordPress settings API
         */
        public function adminNotices(): void {
            settings_errors();
        }

        /**
         * Enqueue scripts and styles
         */
        public function adminEnqueueScripts(): void {
            // Scripts.
            $jqtimepicker_js_path = 'assets/vendor/jquery-timepicker/jquery.ui.timepicker.js';
            wp_register_script(
                'jquery-ui-timepicker',
                $this->options_url . $jqtimepicker_js_path,
                ['jquery', 'jquery-ui-core'],
                filemtime($this->options_path . $jqtimepicker_js_path),
                true
            );

            $wpsf_js_path = 'assets/js/main.js';
            wp_register_script(
                'wpsf',
                $this->options_url . $wpsf_js_path,
                ['jquery'],
                filemtime($this->options_path . $wpsf_js_path),
                true
            );

            wp_enqueue_script('jquery');
            wp_enqueue_script('farbtastic');
            wp_enqueue_media();
            wp_enqueue_script('media-upload');
            wp_enqueue_script('thickbox');
            wp_enqueue_script('jquery-ui-core');
            wp_enqueue_script('jquery-ui-datepicker');
            wp_enqueue_script('jquery-ui-timepicker');
            wp_enqueue_script('wpsf');

            $data = [
                'select_file' => esc_html__('Please select a file to import', 'wpsf'),
                'invalid_file' => esc_html__('Invalid file', 'wpsf'),
                'something_went_wrong' => esc_html__('Something went wrong', 'wpsf'),
            ];
            wp_localize_script('wpsf', 'wpsfVars', $data);

            // Styles.
            $jqtimepicker_css_path = 'assets/vendor/jquery-timepicker/jquery.ui.timepicker.css';
            wp_register_style(
                'jquery-ui-timepicker',
                $this->options_url . $jqtimepicker_css_path,
                [],
                filemtime($this->options_path . $jqtimepicker_css_path)
            );

            $wpsf_css_path = 'assets/css/main.css';
            wp_register_style(
                'wpsf',
                $this->options_url . $wpsf_css_path,
                [],
                filemtime($this->options_path . $wpsf_css_path)
            );

            $jqui_css_path = 'assets/vendor/jquery-ui/jquery-ui.css';
            wp_register_style(
                'jquery-ui-css',
                $this->options_url . $jqui_css_path,
                [],
                filemtime($this->options_path . $jqui_css_path)
            );

            wp_enqueue_style('farbtastic');
            wp_enqueue_style('thickbox');
            wp_enqueue_style('jquery-ui-timepicker');
            wp_enqueue_style('jquery-ui-css');
            wp_enqueue_style('wpsf');

            // Dequeue global style inlined by WordPress since WP 5.9.
            wp_dequeue_style('global-styles');
        }

        /**
         * Adds a filter for settings validation.
         *
         * @param mixed $input Input data.
         * @return array
         */
        public function settingsValidate(mixed $input): array {
            return apply_filters($this->option_group . '_settings_validate', $input);
        }

        /**
         * Displays the "section_description" if specified in $this->settings
         *
         * @param array $args callback args from add_settings_section().
         */
        public function sectionIntro(array $args): void {
            if (!empty($this->settings)) {
                foreach ($this->settings as $section) {
                    if ($section['section_id'] === $args['id']) {
                        $render_class = self::addShowHideClasses($section);

                        if ($render_class) {
                            echo '<span class="' . esc_attr($render_class) . '"></span>';
                        }

                        if (isset($section['section_description']) && $section['section_description']) {
                            echo '<div class="wpsf-section-description wpsf-section-description--' . esc_attr($section['section_id']) . '">' . wp_kses_post($section['section_description']) . '</div>';
                        }

                        break;
                    }
                }
            }
        }

        /**
         * Processes $this->settings and adds the sections and fields via the WordPress settings API
         */
        private function processSettings(): void {
            if (!empty($this->settings)) {
                usort($this->settings, [$this, 'sortArray']);

                foreach ($this->settings as $section) {
                    if (isset($section['section_id'], $section['section_title']) && $section['section_id']) {
                        $page_name = ($this->hasTabs()) ? sprintf('%s_%s', $this->option_group, $section['tab_id']) : $this->option_group;

                        add_settings_section($section['section_id'], $section['section_title'], [$this, 'sectionIntro'], $page_name);

                        if (isset($section['fields']) && is_array($section['fields'])) {
                            foreach ($section['fields'] as $field) {
                                if (isset($field['id'], $field['title']) && $field['id']) {
                                    $tooltip = '';

                                    if (isset($field['link']) && is_array($field['link'])) {
                                        $link_url = (isset($field['link']['url'])) ? esc_html($field['link']['url']) : '';
                                        $link_text = (isset($field['link']['text'])) ? esc_html($field['link']['text']) : esc_html__('Learn More', 'wpsf');
                                        $link_external = !(isset($field['link']['external'])) || (bool) $field['link']['external'];
                                        $link_type = (isset($field['link']['type'])) ? esc_attr($field['link']['type']) : 'tooltip';
                                        $link_target = ($link_external) ? ' target="_blank"' : '';

                                        if ('tooltip' === $link_type) {
                                            $link_text = sprintf('<i class="dashicons dashicons-info wpsf-link-icon" title="%s"><span class="screen-reader-text">%s</span></i>', $link_text, $link_text);
                                        }

                                        $link = ($link_url) ? sprintf(
                                            '<a class="wpsf-label__link" href="%s" %s>%s</a>',
                                            $link_url,
                                            $link_target,
                                            $link_text
                                        ) : '';

                                        if ($link && 'tooltip' === $link_type) {
                                            $tooltip = $link;
                                        } elseif ($link) {
                                            $field['subtitle'] .= (empty($field['subtitle'])) ? $link : sprintf('<br<br>%s', $link);
                                        }
                                    }

                                    $title = sprintf('<span class="wpsf-label">%s %s</span>', $field['title'], $tooltip);

                                    if (!empty($field['subtitle'])) {
                                        $title .= sprintf('<span class="wpsf-subtitle">%s</span>', $field['subtitle']);
                                    }

                                    add_settings_field(
                                        $field['id'],
                                        $title,
                                        [$this, 'generateSetting'],
                                        $page_name,
                                        $section['section_id'],
                                        [
                                            'section' => $section,
                                            'field' => $field,
                                        ]
                                    );
                                }
                            }
                        }
                    }
                }
            }
        }

        /**
         * Sorts an array by the "section_order" key
         *
         * @param array $a
         * @param array $b
         * @return int
         */
        public function sortArray(array $a, array $b): int {
            if (!isset($a['section_order'])) {
                return 0;
            }

            return ($a['section_order'] > $b['section_order']) ? 1 : 0;
        }

        /**
         * Generates the HTML output of the settings fields
         *
         * @param array $args callback args from add_settings_field().
         */
        public function generateSetting(array $args): void {
            $section = $args['section'];
            /**
             * Filter: filter the default setting values for a given option group.
             *
             * @filter wpsf_defaults_<option_group>
             * @since 1.6.9
             * @param mixed $setting_defaults Default values for settings.
             */
            $this->setting_defaults = apply_filters('wpsf_defaults_' . $this->option_group, $this->setting_defaults);

            $args = wp_parse_args($args['field'], $this->setting_defaults);

            $options = get_option($this->option_group . '_settings');

            $args['id'] = ($this->hasTabs()) ? sprintf('%s_%s_%s', $section['tab_id'], $section['section_id'], $args['id']) : sprintf('%s_%s', $section['section_id'], $args['id']);
//            $field_name = isset($args['name']) ? $args['name'] : $args['id'];
            $field_name = $args['name'] ?? $args['id'];
            $args['name'] = $this->generateFieldName($field_name);
//            $args['value'] = (isset($options[$field_name])) ? $options[$field_name] : (isset($args['default']) ? $args['default'] : '');
            $args['value'] = $options[$field_name] ?? ($args['default'] ?? '');

            $args['class'] .= self::addShowHideClasses($args);

            /**
             * Hook: execute callback before a given group.
             *
             * @hook wpsf_before_field_<option_group>
             * @since 1.6.9
             */
            do_action('wpsf_before_field_' . $this->option_group);

            /**
             * Hook: execute callback before a specific field in a given group.
             *
             * @hook wpsf_before_field_<option_group>_<field_id>
             * @since 1.6.9
             */
            do_action('wpsf_before_field_' . $this->option_group . '_' . $args['id']);

            $this->doFieldMethod($args);

            /**
             * Hook: execute callback after a given group.
             *
             * @hook wpsf_after_field_<option_group>
             * @since 1.6.9
             */
            do_action('wpsf_after_field_' . $this->option_group);

            /**
             * Hook: execute callback after a specific field in a given group.
             *
             * @hook wpsf_after_field_<option_group>_<field_id>
             * @since 1.6.9
             */
            do_action('wpsf_after_field_' . $this->option_group . '_' . $args['id']);
        }

        /**
         * Do field method, if it exists
         *
         * @param array $args Field arguments.
         */
        public function doFieldMethod(array $args): void {
            $generate_field_method = sprintf('generate%1$sField', ucfirst($args['type']));

            if (method_exists($this, $generate_field_method)) {
                $this->$generate_field_method($args);
            }
        }

        /**
         * Generate: Text field
         *
         * @param array $args Field arguments.
         */
        public function generateTextField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));

            echo '<input type="text" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="' . esc_attr($args['value']) . '" placeholder="' . esc_attr($args['placeholder']) . '" class="regular-text ' . esc_attr($args['class']) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Hidden field.
         *
         * @param array $args Field arguments.
         */
        public function generateHiddenField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));

            echo '<input type="hidden" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="' . esc_attr($args['value']) . '"  class="hidden-field ' . esc_attr($args['class']) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>';
        }

        /**
         * Generate: Number field
         *
         * @param array $args Field arguments.
         */
        public function generateNumberField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));

            echo '<input type="number" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="' . esc_attr($args['value']) . '" placeholder="' . esc_attr($args['placeholder']) . '" class="regular-text ' . esc_attr($args['class']) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Time field
         *
         * @param array $args Field arguments.
         */
        public function generateTimeField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));

            $timepicker = (!empty($args['timepicker'])) ? htmlentities(wp_json_encode($args['timepicker'])) : null;

            echo '<input type="text" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="' . esc_attr($args['value']) . '" class="timepicker regular-text ' . esc_attr($args['class']) . '" data-timepicker="' . esc_attr($timepicker) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Date field
         *
         * @param array $args Field arguments.
         */
        public function generateDateField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));

            $datepicker = (!empty($args['datepicker'])) ? htmlentities(wp_json_encode($args['datepicker'])) : null;

            echo '<input type="text" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="' . esc_attr($args['value']) . '" class="datepicker regular-text ' . esc_attr($args['class']) . '" data-datepicker="' . esc_attr($datepicker) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>';

            $this->generateDescription($args);
        }

        /**
         * Generate Export Field.
         *
         * @param array $args Field arguments.
         */
        public function generateExportField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));
            $args['value'] = empty($args['value']) ? esc_html__('Export Settings', 'wpsf') : $args['value'];
            $option_group = $this->option_group;
            $export_url = site_url() . '/wp-admin/admin-ajax.php?action=wpsf_export_settings&_wpnonce=' . wp_create_nonce('wpsf_export_settings') . '&option_group=' . $option_group;

            echo '<a target=_blank href="' . esc_url($export_url) . '" class="button" id="' . esc_attr($args['id']) . '">' . esc_html($args['value']) . '</a>';

//            $options = get_option($option_group . '_settings');
            $this->generateDescription($args);
        }

        /**
         * Generate Import Field.
         *
         * @param array $args Field arguments.
         */
        public function generateImportField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));
            $args['value'] = empty($args['value']) ? esc_html__('Import Settings', 'wpsf') : $args['value'];
//            $option_group = $this->option_group;

            echo sprintf(
                '
                <div class="wpsf-import">
                    <div class="wpsf-import__false_btn">
                        <input type="file" name="wpsf-import-field" class="wpsf-import__file_field" id="%1$s" accept=".json">
                        <button type="button" name="wpsf_import_button" class="button wpsf-import__button" id="%2$s">%3$s</button>
                        <input type="hidden" class="wpsf_import_nonce" value="%4$s">
                        <input type="hidden" class="wpsf_import_option_group" value="%5$s">
                    </div>
                    <span class="spinner"></span>
                </div>',
                esc_attr($args['id']),
                esc_attr($args['id']),
                esc_attr($args['value']),
                esc_attr(wp_create_nonce('wpsf_import_settings')),
                esc_attr($this->option_group)
            );

            $this->generateDescription($args);
        }

        /**
         * Generate: Group field
         *
         * Generates a table of subfields, and a javascript template for create new repeatable rows
         *
         * @param array $args Field arguments.
         */
        public function generateGroupField(array $args): void {
            $value = (array)$args['value'];
            $row_count = (!empty($value)) ? count($value) : 1;

            echo '<table id="group-' . esc_attr(str_replace('_', '-', $args['id'])) . '" class="' . esc_attr($args['class']) . ' widefat wpsf-group" cellspacing="0">';

            echo '<tbody>';

            for ($row = 0; $row < $row_count; $row++) {
                echo $this->generateGroupRowTemplate($args, false, $row);
            }

            echo '</tbody>';

            echo '</table>';

            $this->generateDescription($args);

            printf(
                '<script type="text/html" id="%s_template">%s</script>',
                esc_attr($args['id']),
                $this->generateGroupRowTemplate($args, true)
            );

            $this->generateDescription($args);
        }


        /**
         * Generate Image Checkboxes.
         *
         * @param array $args Field arguments.
         *
         * @return void
         */
        public function generateImageCheckboxesField(array $args): void {

            echo '<input type="hidden" name="' . esc_attr($args['name']) . '" value="0">';

            echo '<ul class="wpsf-visual-field wpsf-visual-field--image-checkboxes wpsf-visual-field--grid wpsf-visual-field--cols">';

            foreach ($args['choices'] as $value => $choice) {
                $field_id = sprintf('%s_%s', $args['id'], $value);
                $is_checked = is_array($args['value']) && in_array($value, $args['value'], true);
                $checked_class = $is_checked ? 'wpsf-visual-field__item--checked' : '';

                echo sprintf(
                    '
                    <li class="wpsf-visual-field__item %1$s">
                        <label>
                            <div class="wpsf-visual-field-image-radio__img_wrap">
                                <img src="%2$s" alt="%3$s">
                            </div>
                            <div class="wpsf-visual-field__item-footer">
                                <input type="checkbox" name="%3$s[]" id="%4$s" value="%5$s" class="%6$s" %7$s>
                                <span class="wpsf-visual-field__item-text">%8$s</span>
                            </div>
                        </label>
                    </li>',
                    esc_attr($checked_class),
                    esc_url($choice['image']),
                    esc_attr($args['name']),
                    esc_attr($field_id),
                    esc_attr($value),
                    esc_attr($args['class']),
                    checked(true, $is_checked, false),
                    esc_attr($choice['text'])
                );
            }

            echo '</ul>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Image Radio field
         *
         * @param array $args Field arguments.
         */
        public function generateImageRadioField(array $args): void {
            $args['value'] = esc_html(esc_attr($args['value']));
            $count = count($args['choices']);

            echo sprintf('<ul class="wpsf-visual-field wpsf-visual-field--image-radio wpsf-visual-field--grid wpsf-visual-field--cols wpsf-visual-field--col-%s ">', esc_attr($count));

            foreach ($args['choices'] as $value => $choice) {
                $field_id = sprintf('%s_%s', $args['id'], $value);
                $checked = $value === $args['value'] ? 'checked="checked"' : '';

                echo sprintf(
                    '
                    <li class="wpsf-visual-field__item%1$s">
                        <label>
                            <div class="wpsf-visual-field-image-radio__img_wrap">
                                <img src="%2$s" alt="%3$s">
                            </div>
                            <div class="wpsf-visual-field__item-footer">
                                <input type="radio" name="%3$s" id="%4$s" value="%5$s" class="%6$s" %7$s>
                                <span class="wpsf-visual-field__item-text">%8$s</span>
                            </div>
                        </label>
                    </li>',
                    ($checked ? ' wpsf-visual-field__item--checked' : ''),
                    esc_url($choice['image']),
                    esc_attr($args['name']),
                    esc_attr($field_id),
                    esc_attr($value),
                    esc_attr($args['class']),
                    esc_html($checked),
                    esc_attr($choice['text'])
                );
            }
            echo '</ul>';

            $this->generateDescription($args);
        }

        /**
         * Generate group row template
         *
         * @param array $args Field arguments.
         * @param bool $blank Blank values.
         * @param int $row Iterator.
         *
         * @return string|bool
         */
        public function generateGroupRowTemplate(array $args, bool $blank = false, int $row = 0): bool|string {
            $row_template = false;
            $row_id = (!empty($args['value'][$row]['row_id'])) ? $args['value'][$row]['row_id'] : $row;
            $row_id_value = ($blank) ? '' : $row_id;

            if ($args['subfields']) {
                $row_class = (0 === $row % 2) ? 'alternate' : '';

                $row_template .= sprintf('<tr class="wpsf-group__row %s">', $row_class);

                $row_template .= sprintf('<td class="wpsf-group__row-index"><span>%d</span></td>', $row);

                $row_template .= '<td class="wpsf-group__row-fields">';

                $row_template .= '<input type="hidden" class="wpsf-group__row-id" name="' . sprintf('%s[%d][row_id]', esc_attr($args['name']), esc_attr($row)) . '" value="' . esc_attr($row_id_value) . '">';

                foreach ($args['subfields'] as $subfield) {
                    $subfield = wp_parse_args($subfield, $this->setting_defaults);

//                    $subfield['value'] = ($blank) ? '' : (isset($args['value'][$row][$subfield['id']]) ? $args['value'][$row][$subfield['id']] : '');
                    $subfield['value'] = ($blank) ? '' : ($args['value'][$row][$subfield['id']] ?? '');
                    $subfield['name'] = sprintf('%s[%d][%s]', $args['name'], $row, $subfield['id']);
                    $subfield['id'] = sprintf('%s_%d_%s', $args['id'], $row, $subfield['id']);

                    $class = sprintf('wpsf-group__field-wrapper--%s', $subfield['type']);

                    $row_template .= sprintf('<div class="wpsf-group__field-wrapper %s">', $class);
                    $row_template .= sprintf('<label for="%s" class="wpsf-group__field-label">%s</label>', $subfield['id'], $subfield['title']);

                    ob_start();
                    $this->doFieldMethod($subfield);
                    $row_template .= ob_get_clean();

                    $row_template .= '</div>';
                }

                $row_template .= '</td>';

                $row_template .= '<td class="wpsf-group__row-actions">';

                $row_template .= sprintf('<a href="javascript: void(0);" class="wpsf-group__row-add" data-template="%s_template"><span class="dashicons dashicons-plus-alt"></span></a>', $args['id']);
                $row_template .= '<a href="javascript: void(0);" class="wpsf-group__row-remove"><span class="dashicons dashicons-trash"></span></a>';

                $row_template .= '</td>';

                $row_template .= '</tr>';
            }

            return $row_template;
        }

        /**
         * Generate: Select field
         *
         * @param array $args Field rguments.
         */
        public function generateSelectField(array $args): void {
            $is_multiple = isset($args['multiple']) && filter_var($args['multiple'], FILTER_VALIDATE_BOOLEAN);
            $multiple = $is_multiple ? ' multiple="true" ' : ' ';

            if ($is_multiple) {
                $args['name'] .= '[]';
            }

            $values = (array)$args['value'];
            $values = array_map('strval', $values);

            echo '<select ' . esc_html($multiple) . ' name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" class="' . esc_attr($args['class']) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>';

            foreach ($args['choices'] as $value => $text) {
                if (is_array($text)) {
                    echo sprintf('<optgroup label="%s">', esc_html($value));
                    foreach ($text as $group_value => $group_text) {
                        $selected = in_array((string)$group_value, $values, true) ? ' selected="selected" ' : '';
                        echo sprintf('<option value="%s" %s>%s</option>', esc_attr($group_value), esc_html($selected), esc_html($group_text));
                    }
                    echo '</optgroup>';
                    continue;
                }

                $selected = in_array((string)$value, $values, true) ? ' selected="selected" ' : '';
                echo sprintf('<option value="%s" %s>%s</option>', esc_attr($value), esc_html($selected), esc_html($text));
            }

            echo '</select>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Password field
         *
         * @param array $args Field arguments.
         */
        public function generatePasswordField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));

            echo '<input type="password" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="' . esc_attr($args['value']) . '" placeholder="' . esc_attr($args['placeholder']) . '" class="regular-text ' . esc_attr($args['class']) . '" autocomplete="' . esc_attr($args['autocomplete']) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Textarea field
         *
         * @param array $args Field arguments.
         */
        public function generateTextareaField(array $args): void {
            $args['value'] = esc_html(esc_attr($args['value']));
            $rows = (!empty($args['attributes']['rows'])) ? absint($args['attributes']['rows']) : 5;
            $cols = (!empty($args['attributes']['cols'])) ? absint($args['attributes']['cols']) : 60;

            echo '<textarea name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" placeholder="' . esc_attr($args['placeholder']) . '" rows="' . esc_attr($rows) . '" cols="' . esc_attr($cols) . '" class="' . esc_attr($args['class']) . '" ' . self::arrayToHtmlAttrs($args['attributes']) . '>' . esc_html($args['value']) . '</textarea>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Radio field
         *
         * @param array $args Field arguments.
         */
        public function generateRadioField(array $args): void {
            $args['value'] = esc_html(esc_attr($args['value']));

            foreach ($args['choices'] as $value => $text) {
                $field_id = sprintf('%s_%s', $args['id'], $value);
                $checked = ($value === $args['value']) ? 'checked="checked"' : '';

                echo sprintf('<label><input type="radio" name="%s" id="%s" value="%s" class="%s" %s> %s</label><br>', esc_attr($args['name']), esc_attr($field_id), esc_html($value), esc_attr($args['class']), esc_html($checked), esc_html($text));
            }

            $this->generateDescription($args);
        }

        /**
         * Generate: Checkbox field
         *
         * @param array $args Field arguments.
         */
        public function generateCheckboxField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));
            $checked = ($args['value']) ? 'checked="checked"' : '';

            echo '<input type="hidden" name="' . esc_attr($args['name']) . '" value="0">';
            echo '<label><input type="checkbox" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="1" class="' . esc_attr($args['class']) . '" ' . esc_html($checked) . '> ' . esc_attr($args['desc']) . '</label>';
        }

        /**
         * Generate: Toggle field
         *
         * @param array $args Field arguments.
         */
        public function generateToggleField(array $args): void {
            $args['value'] = esc_attr(stripslashes($args['value']));

            echo '<input type="hidden" name="' . esc_attr($args['name']) . '" value="0">';
            echo '<label class="switch">
                    <input type="checkbox" name="' . esc_attr($args['name']) . '" id="' . esc_attr($args['id']) . '" value="1" class="' . esc_attr($args['class']) .
                    '" ' . checked(true, (bool)$args['value'], false) . '> ' .
                    '<span class="slider"></span>
                </label>';
            echo '<span class="wpsf-description wpsf-toggle-field-description">' . esc_html($args['desc']) . '</span>';
        }

        /**
         * Generate: Checkboxes field
         *
         * @param array $args Field arguments.
         */
        public function generateCheckboxesField(array $args): void {
            echo '<input type="hidden" name="' . esc_attr($args['name']) . '" value="0">';

            echo '<ul class="wpsf-list wpsf-list--checkboxes">';

            foreach ($args['choices'] as $value => $text) {
                $checked = (is_array($args['value']) && in_array((string) $value, array_map('strval', $args['value']), true)) ? 'checked="checked"' : '';
                $field_id = sprintf('%s_%s', $args['id'], $value);

                echo sprintf('<li><label><input type="checkbox" name="%s[]" id="%s" value="%s" class="%s" %s> %s</label></li>', esc_attr($args['name']), esc_attr($field_id), esc_html($value), esc_attr($args['class']), esc_html($checked), esc_html($text));
            }

            echo '</ul>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Color field
         *
         * @param array $args Field arguments.
         */
        public function generateColorField(array $args): void {
            $color_picker_id = sprintf('%s_cp', $args['id']);
            $args['value'] = esc_attr(stripslashes($args['value']));

            echo '<div style="position:relative;">';

            echo sprintf('<input type="text" name="%s" id="%s" value="%s" class="%s">', esc_attr($args['name']), esc_attr($args['id']), esc_attr($args['value']), esc_attr($args['class']));

            echo sprintf('<div id="%s" style="position: absolute; top: 0; left: 190px; background: rgb(255 255 255); z-index: 9999;"></div>', esc_attr($color_picker_id));

            $this->generateDescription($args);

            echo '<script>
                    jQuery(document).ready(function($){
                        const colorPicker = $("#' . esc_attr($color_picker_id) . '");
                        const element = $("#' . esc_attr($args['id']) . '");

                        colorPicker.farbtastic(element);
                        colorPicker.hide();
                        element
                            .on("focus", () => {
                                colorPicker.show();
                            })
                            .on("blur", () => {
                                colorPicker.hide();

                                if(element.val() === "") {
                                    element.val("#");
                                }
                            });
                    });
                </script>';

            echo '</div>';
        }

        /**
         * Generate: File field
         *
         * @param array $args Field arguments.
         */
        public function generateFileField(array $args): void {
            $args['value'] = esc_attr($args['value']);
            $button_id = sprintf('%s_button', $args['id']);

            /**
             * Hook in to generate a file preview e.g. image thumbnail.
             */
            do_action('wpsf_file_field_preview', $args['value'], $args);

            echo sprintf(
                '<input type="text" name="%s" id="%s" value="%s" class="regular-text %s"> ',
                esc_attr($args['name']),
                esc_attr($args['id']),
                esc_html($args['value']),
                esc_attr($args['class'])
            );
            echo sprintf(
                '<input type="button" class="button wpsf-browse" id="%s" value="%s">',
                esc_attr($button_id),
                esc_html__('Browse', 'wpsf')
            );

            $this->generateDescription($args);
            ?>
            <script type='text/javascript'>
                jQuery(document).ready(($) => {
                    // Uploading files
                    let file_frame;
                    const wp_media_post_id = wp.media.model.settings.post.id; // Store the old id.
                    const set_to_post_id = 0;

                    jQuery(document.body).on('click', '#<?php echo esc_attr($button_id); ?>', (event) => {
                        event.preventDefault();

                        // If the media frame already exists, reopen it.
                        if (file_frame) {
                            // Set the post ID to what we want
                            file_frame.uploader.uploader.param('post_id', set_to_post_id);
                            // Open frame
                            file_frame.open();

                            return;
                        } else {
                            // Set the wp.media post id so the uploader grabs the ID we want when initialised.
                            wp.media.model.settings.post.id = set_to_post_id;
                        }

                        // Create the media frame.
                        file_frame = wp.media.frames.file_frame = wp.media({
                            title: '<?php echo esc_html__('Select a image to upload', 'wpsf'); ?>',
                            button: {
                                text: '<?php echo esc_html__('Use this image', 'wpsf'); ?>',
                            },
                            multiple: false // Set to true to allow multiple files to be selected
                        });

                        // When an image is selected, run a callback.
                        file_frame.on('select', () => {
                            // We set multiple to false so only get one image from the uploader
                            const attachment = file_frame.state().get('selection').first().toJSON();

                            // Do something with attachment.id and/or attachment.url here
                            $('#image-preview').attr('src', attachment.url).css('width', 'auto');
                            $('#image_attachment_id').val(attachment.id);
                            $('#<?php echo esc_attr($args['id']); ?>').val(attachment.url);

                            // Restore the main post ID
                            wp.media.model.settings.post.id = wp_media_post_id;
                        });

                        // Finally, open the modal
                        file_frame.open();
                    });

                    // Restore the main ID when the add media button is pressed
                    jQuery('a.add_media').on('click', () => {
                        wp.media.model.settings.post.id = wp_media_post_id;
                    });
                });
            </script>
            <?php
        }

        /**
         * Generate: Editor field
         *
         * @param array $args Field arguments.
         */
        public function generateEditorField(array $args): void {
            $settings = (isset($args['editor_settings']) && is_array($args['editor_settings'])) ? $args['editor_settings'] : [];
            $settings['textarea_name'] = $args['name'];

            wp_editor($args['value'], $args['id'], $settings);

            $this->generateDescription($args);
        }

        /**
         * Generate: Code editor field
         *
         * @param array $args Field arguments.
         */
        public function generateCodeEditorField(array $args): void {
            printf(
                '<textarea name="%s" id="%s" placeholder="%s" rows="5" cols="60" class="%s">%s</textarea>',
                esc_attr($args['name']),
                esc_attr($args['id']),
                esc_attr($args['placeholder']),
                esc_attr($args['class']),
                esc_html($args['value'])
            );

            $settings = wp_enqueue_code_editor(['type' => esc_attr($args['mimetype'])]);

            wp_add_inline_script(
                'code-editor',
                sprintf(
                    'jQuery( function() { wp.codeEditor.initialize( "%s", %s ); } );',
                    esc_attr($args['id']),
                    wp_json_encode($settings)
                )
            );

            $this->generateDescription($args);
        }

        /**
         * Generate: Custom field
         *
         * @param array $args Field arguments.
         */
        public function generateCustomField(array $args): void {
            if (isset($args['output']) && is_callable($args['output'])) {
                call_user_func($args['output'], $args);
                return;
            }

//            echo (isset($args['output'])) ? $args['output'] : $args['default']; // This output isn't easily escaped.
            echo $args['output'] ?? $args['default']; // This output isn't easily escaped.
        }

        /**
         * Generate: Multi Inputs field
         *
         * @param array $args Field arguments.
         */
        public function generateMultiInputsField(array $args): void {
            $field_titles = array_keys($args['default']);
            $values = array_values($args['value']);

            echo '<div class="wpsf-multifields">';

            $i = 0;
            $c = count($values);

            while ($i < $c) {
                $field_id = sprintf('%s_%s', $args['id'], $i);
                $value = esc_attr(stripslashes($values[$i]));

                echo '<div class="wpsf-multifields__field">';
                echo '<input type="text" name="' . esc_attr($args['name']) . '[]" id="' . esc_attr($field_id) . '" value="' . esc_attr($value) . '" class="regular-text ' . esc_attr($args['class']) . '" placeholder="' . esc_attr($args['placeholder']) . '">';
                echo '<br><span>' . esc_html($field_titles[$i]) . '</span>';
                echo '</div>';

                $i++;
            }

            echo '</div>';

            $this->generateDescription($args);
        }

        /**
         * Generate: Field ID
         *
         * @param mixed $id Field ID.
         *
         * @return string
         */
        public function generateFieldName(mixed $id): string {
            return sprintf('%s_settings[%s]', $this->option_group, $id);
        }

        /**
         * Generate: Description
         *
         * @param array $args Field arguments.
         */
        public function generateDescription(array $args): void {
            $classes = 'wpsf-description';
            $description = (!empty($args['desc'])) ? $args['desc'] : false;
            $descriptions = [];

            // Add the main description.
            if ($description) {
                $descriptions[] = [
                    'classes' => $classes,
                    // Serialize group field data to prevent errors.
                    'value' => (is_array($args['value'])) ? serialize($args['value']) : $args['value'],
                    'description' => $description,
                ];
            }

            // Output any conditional descriptions that exist.
            if ('select' === $args['type'] && !empty($args['conditional_desc']) && is_array($args['conditional_desc'])) {
                foreach ($args['conditional_desc'] as $value => $conditional_description) {
                    if ($conditional_description) {
                        // Add a class to hide descriptions for other values.
                        if ($args['value'] !== $value) {
                            $classes .= ' wpsf-hide-description';
                        }

                        $descriptions[] = [
                            'classes' => $classes,
                            'value' => $value,
                            'description' => $conditional_description,
                        ];
                    }
                }
            }

            // Output all descriptions.
            foreach ($descriptions as $description_data) {
                printf(
                    '<p class="%s" data-value="%s">%s</p>',
                    esc_attr($description_data['classes']),
                    esc_attr($description_data['value']),
                    wp_kses_post($description_data['description'])
                );
            }
        }

        /**
         * Output the settings form
         */
        public function settings(): void {
            /**
             * Hook: execute callback before the settings form for a given group.
             *
             * @hook wpsf_before_settings_<option_group>
             * @since 1.6.9
             */
            do_action('wpsf_before_settings_' . $this->option_group);
            ?>

            <form action="options.php" method="post" novalidate enctype="multipart/form-data">
                <?php
                /**
                 * Hook: execute callback before the settings fields for a given group.
                 *
                 * @hook wpsf_before_settings_fields_<option_group>
                 * @since 1.6.9
                 */
                do_action('wpsf_before_settings_fields_' . $this->option_group);
                settings_fields($this->option_group);

                /**
                 * Hook: execute callback to output the settings sections for a given group.
                 *
                 * @hook wpsf_do_settings_sections_<option_group>
                 * @since 1.6.9
                 */
                do_action('wpsf_do_settings_sections_' . $this->option_group);

                // Output the settings sections for a given group.
                if (apply_filters('wpsf_show_save_changes_button_' . $this->option_group, true)) {
                    ?>
                    <p class="submit">
                        <input type="submit" class="button-primary" value="<?php esc_attr_e('Save Changes'); ?>">
                    </p>
                    <?php
                } ?>
            </form>

            <?php
            /**
             * Hook: execute callback after the settings form for a given group.
             *
             * @hook wpsf_after_settings_<option_group>
             * @since 1.6.9
             */
            do_action('wpsf_after_settings_' . $this->option_group);
        }

        /**
         * Helper: Get Settings
         *
         * @return array
         */
        public function getSettings(): array {
            $settings_name = $this->option_group . '_settings';

            static $settings = [];

            if (isset($settings[$settings_name])) {
                return $settings[$settings_name];
            }

            $saved_settings = get_option($this->option_group . '_settings');
            $settings[$settings_name] = [];

            if (!$this->settings) {
                return $settings[$settings_name];
            }

            foreach ($this->settings as $section) {
                if (empty($section['fields'])) {
                    continue;
                }

                foreach ($section['fields'] as $field) {
                    if (!empty($field['default']) && is_array($field['default'])) {
                        $field['default'] = array_values($field['default']);
                    }

                    // If a field name override has been provided, use it.
                    if (!empty($field['name'])) {
                        $setting_key = $field['name'];
                    } else {
                        $setting_key = ($this->hasTabs()) ? sprintf('%s_%s_%s', $section['tab_id'], $section['section_id'], $field['id']) : sprintf('%s_%s', $section['section_id'], $field['id']);
                    }

                    if (isset($saved_settings[$setting_key])) {
                        $settings[$settings_name][$setting_key] = $saved_settings[$setting_key];
                    } else {
//                        $settings[$settings_name][$setting_key] = (isset($field['default'])) ? $field['default'] : false;
                        $settings[$settings_name][$setting_key] = $field['default'] ?? false;
                    }
                }
            }

            return $settings[$settings_name];
        }

        /**
         * Tabless Settings sections
         */
        public function doTablessSettingsSections(): void {
            ?>
            <div class="wpsf-section wpsf-tabless">
                <?php do_settings_sections($this->option_group); ?>
            </div>
            <?php
        }

        /**
         * Tabbed Settings sections
         */
        public function doTabbedSettingsSections(): void {
            $i = 0;

            foreach ($this->tabs as $tab_data) {
                $tab_additional_classes = esc_attr($tab_data['id']);

                if (0 === $i) {
                    $tab_additional_classes .= ' wpsf-tab--active';
                }

                ?>
                <div id="tab-<?php echo esc_attr($tab_data['id']); ?>" class="wpsf-section wpsf-tab wpsf-tab--<?php echo $tab_additional_classes; ?>">
                    <div class="postbox">
                        <?php do_settings_sections(sprintf('%s_%s', $this->option_group, $tab_data['id'])); ?>
                    </div>
                </div>
                <?php

                $i++;
            }
        }

        /**
         * Output the tab links
         */
        public function tabLinks(): void {
            // Check if the tab links should be displayed for this option group.
            if (!apply_filters('wpsf_show_tab_links_' . $this->option_group, true)) {
                return;
            }

            // Hook: execute callback before the tab links for a given option group.
            do_action('wpsf_before_tab_links_' . $this->option_group);
            ?>
            <ul class="wpsf-nav">
                <?php
                $i = 0;

                foreach ($this->tabs as $tab_data) {
                    if (!$this->tabHasSettings($tab_data['id'])) {
                        continue;
                    }

                    if (!isset($tab_data['class'])) {
                        $tab_data['class'] = '';
                    }

                    $tab_data['class'] .= self::addShowHideClasses($tab_data);

                    $active = (0 === $i) ? 'wpsf-nav__item--active' : '';
                    ?>
                    <li class="wpsf-nav__item <?php echo esc_attr($active); ?>">
                        <a class="wpsf-nav__item-link <?php echo esc_attr($tab_data['class']); ?>" href="#tab-<?php echo esc_attr($tab_data['id']); ?>">
                            <?php echo wp_kses_post($tab_data['title']); ?>
                        </a>
                    </li>
                    <?php

                    $i++;
                }
                ?>

                <li class="wpsf-nav__item wpsf-nav__item--last">
                    <input type="submit" class="button-primary wpsf-button-submit" value="<?php esc_attr_e('Save Changes'); ?>">
                </li>
            </ul>

            <?php // Add this here so notices are moved. ?>
            <div class="wrap wpsf-notices"><h2>&nbsp;</h2></div>
            <?php
            // Hook: execute callback after the tab links for a given option group.
            do_action('wpsf_after_tab_links_' . $this->option_group);
        }

        /**
         * Does this tab have settings?
         *
         * @param string $tab_id Tab ID.
         *
         * @return bool
         */
        public function tabHasSettings(string $tab_id): bool {
            if (empty($this->settings)) {
                return false;
            }

            foreach ($this->settings as $settings_section) {
                if ($tab_id !== $settings_section['tab_id']) {
                    continue;
                }

                return true;
            }

            return false;
        }

        /**
         * Check if this settings instance has tabs
         */
        public function hasTabs(): bool {
            if (!empty($this->tabs)) {
                return true;
            }

            return false;
        }

        /**
         * Add Show Hide Classes.
         *
         * @param array $args Field arguments.
         * @param string $type Type.
         */
        public static function addShowHideClasses(array $args, string $type = 'show_if'): string {
            $class = '';
            $slug = ' ' . str_replace('_', '-', $type);

            if (isset($args[$type]) && is_array($args[$type])) {
                $class .= $slug;

                foreach ($args[$type] as $condition) {
                    if (isset($condition['field']) && $condition['value']) {
                        $value_string = '';

                        foreach ($condition['value'] as $value) {
                            if (!empty($value_string)) {
                                $value_string .= '||';
                            }

                            $value_string .= $value;
                        }

                        if (!empty($value_string)) {
                            $class .= $slug . '--' . $condition['field'] . '===' . $value_string;
                        }
                    } else {
                        $and_string = '';

                        foreach ($condition as $and_condition) {
                            if (!isset($and_condition['field'], $and_condition['value'])) {
                                continue;
                            }

                            if (!empty($and_string)) {
                                $and_string .= '&&';
                            }

                            $value_string = '';

                            foreach ($and_condition['value'] as $value) {
                                if (!empty($value_string)) {
                                    $value_string .= '||';
                                }

                                $value_string .= $value;
                            }

                            if (!empty($value_string)) {
                                $and_string .= $and_condition['field'] . '===' . $value_string;
                            }
                        }

                        if (!empty($and_string)) {
                            $class .= $slug . '--' . $and_string;
                        }
                    }
                }
            }

            // Run the function again with hide if.
            if ('hide_if' !== $type) {
                $class .= self::addShowHideClasses($args, 'hide_if');
            }

            return $class;
        }

        /**
         * Handle export settings action.
         */
        public static function exportSettings(): void {
            $_wpnonce = filter_input(INPUT_GET, '_wpnonce');
            $option_group = filter_input(INPUT_GET, 'option_group');

            if (empty($_wpnonce) || !wp_verify_nonce($_wpnonce, 'wpsf_export_settings')) {
                wp_die(esc_html__('Action failed.', 'wpsf'));
            }

            if (empty($option_group)) {
                wp_die(esc_html__('No option group specified.', 'wpsf'));
            }

            $options = get_option($option_group . '_settings');

            header('Content-Disposition: attachment; filename=wpsf-settings-' . $option_group . '.json');

            wp_send_json($options);
        }

        /**
         * Import settings.
         */
        public function importSettings(): void {
            $_wpnonce = filter_input(INPUT_POST, '_wpnonce');
            $option_group = filter_input(INPUT_POST, 'option_group');
            $settings = filter_input(INPUT_POST, 'settings');

            if ($option_group !== $this->option_group) {
                return;
            }

            // verify nonce.
            if (empty($_wpnonce) || !wp_verify_nonce($_wpnonce, 'wpsf_import_settings')) {
                wp_send_json_error();
            }

            // check if $settings is a valid json.
            if (!is_string($settings) || !is_array(json_decode($settings, true))) {
                wp_send_json_error();
            }

            $settings_data = json_decode($settings, true);
            update_option($option_group . '_settings', $settings_data);

            wp_send_json_success();
        }

        /**
         * Helper: Array to HTML Attributes
         */
        public static function arrayToHtmlAttrs(array $array = []): false|string {
            if (!is_array($array) || empty($array)) {
                return false;
            }

            $return = '';

            foreach ($array as $key => $value) {
                if ('' === $value) {
                    continue;
                }

                $return .= sprintf('%s="%s" ', $key, esc_attr($value));
            }

            return $return;
        }
    }
}

if (!function_exists('wpsf_get_setting')) {
    /**
     * Get a setting from an option group
     *
     * @param string $option_group Option group.
     * @param string $section_id May also be prefixed with tab ID.
     * @param string $field_id Field ID.
     * @return mixed
     */
    function wpsf_get_setting(string $option_group, string $section_id, string $field_id): mixed {
        $options = get_option($option_group . '_settings');
        $options_id = $section_id . '_' . $field_id;

        return $options[$options_id] ?? false;
    }
}

if (!function_exists('wpsf_delete_settings')) {
    /**
     * Delete all the saved settings from a settings file/option group
     *
     * @param string $option_group Option group.
     */
    function wpsf_delete_settings(string $option_group): void {
        delete_option($option_group . '_settings');
    }
}
