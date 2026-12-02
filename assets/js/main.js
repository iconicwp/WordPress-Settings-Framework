(function ($, document) {
    'use strict';

    const wpsf = {
        cache: () => {
            wpsf.els = {};
            wpsf.vars = {};

            wpsf.els.tabLinks = $('.wpsf-nav__item-link');
            wpsf.els.submitButton = $('.wpsf-button-submit');
        },
        onReady: () => {
            // on ready stuff here
            wpsf.cache();
            wpsf.triggerDynamicFields();
            wpsf.setupGroups();
            wpsf.tabs.watch();
            wpsf.watchSubmit();
            wpsf.controlGroups();
            wpsf.setupVisualRadioCheckboxField();
            wpsf.importer.init();

            $(document.body).on(
                'change',
                'input, select, textarea, .wpsf-visual-field input[type="radio"], .wpsf-visual-field input[type="checkbox"]',
                wpsf.controlGroups
            );
        },
        /**
         * Trigger dynamic fields
         */
        triggerDynamicFields: () => {
            wpsf.setupTimepickers();
            wpsf.setupDatepickers();
            wpsf.setupSelects();
        },
        /**
         * Set up the main tabs for the settings page
         */
        tabs: {
            /**
             * Watch for tab clicks.
             */
            watch: () => {
                const tabId = wpsf.tabs.getTabId();

                if (tabId) {
                    wpsf.tabs.setActiveTab(tabId);
                }

                wpsf.els.tabLinks.on('click', function (e) {
                    // Show tab
                    const tabId = $(this).attr('href');

                    wpsf.tabs.setActiveTab(tabId);

                    e.preventDefault();
                });

                $('.wsf-internal-link').click(wpsf.tabs.followLink);
            },
            /**
             * Is storage available.
             */
            hasStorage: 'undefined' !== typeof (Storage),

            /**
             * Handle click on the Internal link.
             *
             * Format of link is #tab-id|field-id. Field-id can be skipped.
             *
             * @param {*} e
             * @returns
             */
            followLink: function (e) {
                e.preventDefault();

                const href = $(this).attr('href');
                let tabId;
                let parts;
                let elementId;

                if (href.indexOf('#tab-') !== 0) {
                    return;
                }

                // has "|" i.e. element ID.
                if (href.indexOf('|') > 0) {
                    parts = href.split('|');
                    tabId = parts[0];
                    elementId = parts[1];
                } else {
                    tabId = href;
                }

                wpsf.tabs.setActiveTab(tabId);

                if (elementId) {
                    $('html, body').animate({scrollTop: $(`#${elementId}`).offset().top - 100}, 'fast');
                }
            },
            /**
             * Store tab ID.
             *
             * @param tabId
             */
            setTabId: (tabId) => {
                if (!wpsf.tabs.hasStorage) {
                    return;
                }

                localStorage.setItem(wpsf.tabs.getOptionPage() + '_wpsf_tab_id', tabId);
            },
            /**
             * Get tab ID.
             *
             * @returns {boolean}
             */
            getTabId: () => {
                // If the tab id is specified in the URL hash, use that.
                if (window.location.hash) {
                    // Check if hash is a tab.
                    if ($(`.wpsf-nav a[href="${window.location.hash}"]`).length) {
                        return window.location.hash;
                    }
                }

                if (!wpsf.tabs.hasStorage) {
                    return false;
                }

                return localStorage.getItem(wpsf.tabs.getOptionPage() + '_wpsf_tab_id');
            },
            /**
             * Set active tab.
             *
             * @param tabId
             */
            setActiveTab: (tabId) => {
                let $tab = $(tabId);
                let $tabLink = $('.wpsf-nav__item-link[href="' + tabId + '"]');

                if ($tab.length <= 0 || $tabLink.length <= 0) {
                    // Reset to first available tab.
                    $tabLink = $('.wpsf-nav__item-link').first();
                    tabId = $tabLink.attr('href');
                    $tab = $(tabId);
                }

                // Set tab link active class
                wpsf.els.tabLinks.parent().removeClass('wpsf-nav__item--active');
                $('a[href="' + tabId + '"]').parent().addClass('wpsf-nav__item--active');

                // Show tab
                $('.wpsf-tab').removeClass('wpsf-tab--active');
                $tab.addClass('wpsf-tab--active');

                wpsf.tabs.setTabId(tabId);
            },
            /**
             * Get unique option page name.
             *
             * @returns {jQuery|string|undefined}
             */
            getOptionPage: () => {
                return $('input[name="option_page"]').val();
            }
        },
        /**
         * Set up timepickers
         */
        setupTimepickers: () => {
            $('.timepicker').not('.hasTimepicker').each(function () {
                let timepickerArgs = $(this).data('timepicker');

                // It throws an error if empty string is passed.
                if ('' === timepickerArgs) {
                    timepickerArgs = {};
                }

                $(this).timepicker(timepickerArgs);
            });
        },
        /**
         * Set up datepickers
         */
        setupDatepickers: () => {
            $(document).on('focus', '.datepicker:not(.hasTimepicker)', function () {
                let datepickerArgs = $(this).data('datepicker');

                // It throws an error if empty string is passed.
                if ('' === datepickerArgs) {
                    datepickerArgs = {};
                }

                $(this).datepicker(datepickerArgs);
            });

            // Empty altField if datepicker field is emptied.
            $(document).on('change', '.datepicker', function () {
                const datepicker = $(this).data('datepicker');

                if (!$(this).val() && datepicker.settings && datepicker.settings.altField) {
                    $(datepicker.settings.altField).val('');
                }
            });
        },
        /**
         * Set up selects
         */
        setupSelects: () => {
            // Show/Hide descriptions based on selected value.
            $(document).on('change', '.form-table select', function () {
                const value = $(this).val();

                $(this).siblings('.wpsf-description').hide();
                $(this).siblings(`.wpsf-description[data-value="${value}"]`).show();
            });
        },
        /**
         * Setup repeatable groups
         */
        setupGroups: () => {
            wpsf.reindexGroups();

            // add row
            $(document).on('click', '.wpsf-group__row-add', function () {
                const $group = $(this).closest('.wpsf-group');
                const $row = $(this).closest('.wpsf-group__row');
                const templateName = $(this).data('template');
                const $template = $($('#' + templateName).html());

                $template.find('.wpsf-group__row-id').val(wpsf.generateRandomId());
                $row.after($template);
                wpsf.reindexGroup($group);
                wpsf.triggerDynamicFields();
                $row.trigger('wpsfGroupRowAdded', [$row]);

                return false;
            });

            // remove row

            $(document).on('click', '.wpsf-group__row-remove', function () {
                const $group = $(this).closest('.wpsf-group');
                const $row = $(this).closest('.wpsf-group__row');

                $row.remove();
                wpsf.reindexGroup($group);

                return false;
            });
        },
        /**
         * Generate random ID.
         *
         * @returns {string}
         */
        generateRandomId: () => {
            return (
                Number(String(Math.random()).slice(2))
                + Date.now()
                + Math.round(performance.now())
            ).toString(36);
        },

        /**
         * Reindex all groups.
         */
        reindexGroups: () => {
            const $groups = jQuery('.wpsf-group');

            if ($groups.length <= 0) {
                return;
            }

            $groups.each(function (index, group) {
                void index;

                wpsf.reindexGroup(jQuery(group));
            });
        },
        /**
         * Reindex a group of repeatable rows
         *
         * @param $group
         */
        reindexGroup: ($group) => {
            const reindexAttributes = ['class', 'id', 'name', 'data-datepicker'];

            if (1 === $group.find('.wpsf-group__row').length) {
                $group.find('.wpsf-group__row-remove').hide();
            } else {
                $group.find('.wpsf-group__row-remove').show();
            }

            $group.find('.wpsf-group__row').each(function (index) {
                $(this).removeClass('alternate');

                if (index % 2 === 0) {
                    $(this).addClass('alternate');
                }

                $(this).find('input, select').each(function () {
                    const thisInput = this;
                    const name = jQuery(this).attr('name');

                    if (typeof name !== typeof undefined && name !== false) {
                        $(thisInput).attr('name', name.replace(/\[\d+]/, '[' + index + ']'));
                    }

                    $.each(thisInput.attributes, function () {
                        if (this.name && thisInput && $.inArray(this.name, reindexAttributes) > -1) {
                            $(thisInput).attr(this.name, this.value.replace(/_\d+_/, '_' + index + '_'));
                        }
                    });
                });

                $(this).find('.wpsf-group__row-index span').html(index);
            });
        },
        /**
         * Watch submit click.
         */
        watchSubmit: () => {
            wpsf.els.submitButton.on('click', function () {
                const $button = $(this);
                const $wrapper = $button.closest('.wpsf-settings');
                const $form = $wrapper.find('form').first();

                $form.submit();
            });
        },
        /**
         * Dynamic control groups.
         */
        controlGroups: () => {
            // If show if, hide by default.
            $('.show-if').each(function (index) {
                void index;

                const element = $(this);
                const parentTag = element.parent().prop('nodeName').toLowerCase();

                // Field.
                if ('td' === parentTag || 'label' === parentTag || wpsf.isVisualField(element)) {
                    element.closest('tr').hide();

                    wpsf.maybeShowElement(element, () => {
                        element.closest('tr').show();
                    });
                }

                // Tab.
                if ('li' === parentTag) {
                    element.closest('li').hide();

                    wpsf.maybeShowElement(element, () => {
                        element.closest('li').show();
                    });
                }

                // Section.
                if ('div' === parentTag && !wpsf.isVisualField(element)) {
                    element.prev().hide();
                    element.next().hide();

                    if (element.next().hasClass('wpsf-section-description')) {
                        element.next().next().hide();
                    }

                    wpsf.maybeShowElement(element, () => {
                        element.prev().show();
                        element.next().show();

                        if (element.next().hasClass('wpsf-section-description')) {
                            element.next().next().show();
                        }
                    });
                }
            });

            // If hide if, show by default.
            $('.hide-if').each(function (index) {
                void index;

                const element = $(this);
                const parentTag = element.parent().prop('nodeName').toLowerCase();

                // Field.
                if ('td' === parentTag || 'label' === parentTag || wpsf.isVisualField(element)) {
                    element.closest('tr').show();

                    wpsf.maybeHideElement(element, () => {
                        element.closest('tr').hide();
                    });
                }

                // Tab.
                if ('li' === parentTag) {
                    element.closest('li').show();

                    wpsf.maybeHideElement(element, () => {
                        element.closest('li').hide();
                    });
                }

                // Section.
                if ('div' === parentTag && !wpsf.isVisualField(element)) {
                    element.prev().show();
                    element.next().show();

                    if (element.next().hasClass('wpsf-section-description')) {
                        element.next().next().show();
                    }

                    wpsf.maybeHideElement(element, () => {
                        element.prev().hide();
                        element.next().hide();

                        if (element.next().hasClass('wpsf-section-description')) {
                            element.next().next().hide();
                        }
                    });
                }
            });
        },
        /**
         * Is the element part of a visual field?
         *
         * @param {object} element Element.
         */
        isVisualField: function (element) {
            return element.parent().hasClass('wpsf-visual-field__item-footer');
        },
        /**
         * Maybe Show Element.
         *
         * @param {object} element Element.
         * @param {function} callback Callback.
         */
        maybeShowElement: function (element, callback) {
            const classes = element.attr('class').split(/\s+/);
            const controllers = classes.filter((item) => {
                return item.includes('show-if--');
            });

            Array.from(controllers).forEach((controlGroup) => {
                const item = controlGroup.replace('show-if--', '');

                if (item.includes('&&')) {
                    const andGroup = item.split('&&');
                    let showItem = true;

                    Array.from(andGroup).forEach((andItem) => {
                        if (!wpsf.getShowItemBool(andItem, showItem)) {
                            showItem = false;
                        }
                    });

                    if (showItem) {
                        callback();
                    }
                } else {
                    let showItem = true;
                    showItem = wpsf.getShowItemBool(item, showItem);

                    if (showItem) {
                        callback();
                    }
                }
            });
        },

        /**
         * Maybe Hide Element.
         *
         * @param {object} element Element.
         * @param {function} callback Callback.
         */
        maybeHideElement: function (element, callback) {
            const classes = element.attr('class').split(/\s+/);
            const controllers = classes.filter(function (item) {
                return item.includes('hide-if--');
            });

            Array.from(controllers).forEach(function (controlGroup) {
                const item = controlGroup.replace('hide-if--', '');

                if (item.includes('&&')) {
                    const andGroup = item.split('&&');
                    let hideItem = true;

                    Array.from(andGroup).forEach(function (andItem) {
                        if (!wpsf.getShowItemBool(andItem, hideItem)) {
                            hideItem = false;
                        }
                    });

                    if (hideItem) {
                        callback();
                    }
                } else {
                    let hideItem = true;
                    hideItem = wpsf.getShowItemBool(item, hideItem);

                    if (hideItem) {
                        callback();
                    }
                }
            });
        },
        /**
         * Get Show Item Bool.
         *
         * @param {object} item - Item to check.
         * @param {bool} show - Show or hide.
         * @returns {bool}
         */
        getShowItemBool: (item, show = true) => {
            const split = item.split('===');
            const control = split[0];
            const values = split[1].split('||');
            const controlValue = wpsf.getControllerValue(control, values);

            if (!values.includes(controlValue)) {
                show = !show;
            }

            return show;
        },
        /**
         * Return the control value.
         */
        getControllerValue: (id, values) => {
            let control = $('#' + id);

            // This may be an image_radio field.
            if (!control.length && values.length) {
                control = $('#' + id + '_' + values[0]);
            }

            if (control.length && ('checkbox' === control.attr('type') || 'radio' === control.attr('type'))) {
                control = (control.is(':checked')) ? control : false;
            }

            let value = (control.length) ? control.val() : 'undefined';

            if (typeof value === 'undefined') {
                value = '';
            }

            return value.toString();
        },
        /**
         * Add checked class when radio button changes.
         */
        setupVisualRadioCheckboxField: () => {
            const checkedClass = 'wpsf-visual-field__item--checked';

            $(document).on('change', '.wpsf-visual-field input[type="radio"], .wpsf-visual-field input[type="checkbox"]', function () {
                const $this = $(this);
                const $list = $this.closest('.wpsf-visual-field');
                const $listItem = $this.closest('.wpsf-visual-field__item');
                const $checked = $list.find('.' + checkedClass);
                const isMultiSelect = $list.hasClass('wpsf-visual-field--image-checkboxes');

                if (isMultiSelect) {
                    if ($this.prop('checked')) {
                        $listItem.addClass(checkedClass);
                    } else {
                        $listItem.removeClass(checkedClass);
                    }
                } else {
                    $checked.removeClass(checkedClass);
                    $listItem.addClass(checkedClass);
                }
            });
        },
        /**
         * Import related functions.
         */
        importer: {
            init: () => {
                $('.wpsf-import__button').click(function () {
                    $(this).parent().find('.wpsf-import__file_field').trigger('click');
                });

                $('.wpsf-import__file_field').change(function (e) {
                    void e;

                    const $this = $(this);
                    const $td = $this.closest('td');
                    const fileField = $this.get(0);
                    const wpsfImportNonce = $td.find('.wpsf_import_nonce').val();
                    const wpsfImportOptionGroup = $td.find('.wpsf_import_option_group').val();
                    let settings = '';

                    if ('undefined' === typeof fileField.files[0]) {
                        /* jshint ignore:start */
                        alert(wpsfVars.select_file); // eslint-disable-line
                        /* jshint ignore:end */

                        return;
                    }

                    if (!confirm('Are you sure you want to override existing setting?')) {
                        return;
                    }

                    wpsf.importer.readFileText(fileField.files[0], function (content) {
                        try {
                            JSON.parse(content);
                            settings = content;
                        } catch (e) {
                            void e;
                            settings = false;

                            /* jshint ignore:start */
                            alert(wpsfVars.invalid_file); // eslint-disable-line
                            /* jshint ignore:end */
                        }

                        if (!settings) {
                            return;
                        }

                        $td.find('.spinner').addClass('is-active');
                        // Run an ajax call to save settings.
                        $.ajax({
                            url: 'admin-ajax.php',
                            type: 'POST',
                            data: {
                                action: 'wpsf_import_settings',
                                settings: settings,
                                option_group: wpsfImportOptionGroup, // jshint ignore:line
                                _wpnonce: wpsfImportNonce
                            },
                            success: function (response) {
                                if (response.success) {
                                    location.reload();
                                } else {
                                    console.log('Something went wrong…');

                                    /* jshint ignore:start */
                                    alert(wpsfVars.something_went_wrong); // eslint-disable-line
                                    /* jshint ignore:end */
                                }

                                $td.find('.spinner').removeClass('is-active');
                            }
                        });
                    });
                });
            },
            /**
             * Read File text.
             *
             * @param {string} file - File to read.
             * @param {function} callback - Callback function.
             */
            readFileText: (file, callback) => {
                const reader = new FileReader();

                reader.readAsText(file);
                reader.onload = () => {
                    callback(reader.result);
                };
            }
        }
    };

    $(document).ready(wpsf.onReady);

    // Expose WPSF methods for use elsewhere.
    window.wpsf = wpsf;
}(jQuery, document));
