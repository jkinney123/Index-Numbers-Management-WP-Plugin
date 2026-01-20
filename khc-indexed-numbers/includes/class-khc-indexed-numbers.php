<?php

if (!defined('ABSPATH')) {
    exit;
}

class KHC_Indexed_Numbers
{

    /**
     * Singleton instance.
     *
     * @var KHC_Indexed_Numbers|null
     */
    protected static $instance = null;

    /**
     * DB table names.
     */
    protected $numbers_table;
    protected $updates_table;

    /**
     * Get singleton instance.
     *
     * @return KHC_Indexed_Numbers
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Constructor.
     */
    protected function __construct()
    {
        global $wpdb;

        $this->numbers_table = $wpdb->prefix . 'khc_indexed_numbers';
        $this->updates_table = $wpdb->prefix . 'khc_indexed_number_updates';

        // Shortcodes
        add_shortcode('indexed_number', [$this, 'shortcode_indexed_number']);

        // Admin UI
        if (is_admin()) {
            add_action('admin_menu', [$this, 'register_admin_pages']);
            add_action('admin_post_khc_run_ai_check', [$this, 'handle_manual_ai_run']);
            add_action('admin_post_khc_approve_indexed_update', [$this, 'handle_approve_update']);
            add_action('admin_post_khc_reject_indexed_update', [$this, 'handle_reject_update']);
            add_action('admin_post_khc_save_indexed_number', [$this, 'handle_save_indexed_number']);
            add_action('admin_post_khc_delete_indexed_number', [$this, 'handle_delete_indexed_number']);
            add_action('admin_notices', [$this, 'admin_pending_notice']);

        }

        // Cron
        add_action('khc_indexed_numbers_update_event', [$this, 'run_indexed_number_updates']);
    }

    /**
     * Shortcode: [indexed_number key="..." format="currency" show_cite="true"]
     */
    public function shortcode_indexed_number($atts)
    {
        $atts = shortcode_atts(
            [
                'key' => '',
                'format' => 'raw',   // raw|currency|percent
                'show_cite' => 'false',
            ],
            $atts,
            'indexed_number'
        );

        if (empty($atts['key'])) {
            return '';
        }

        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$this->numbers_table} WHERE `key` = %s AND status = 'active' LIMIT 1",
                $atts['key']
            )
        );

        if (!$row) {
            return '';
        }

        $value = (float) $row->current_value;

        switch ($atts['format']) {
            case 'currency':
                $value = '$' . number_format($value, 0);
                break;
            case 'percent':
                $value = rtrim(rtrim(number_format($value, 2), '0'), '.') . '%';
                break;
        }

        $output = esc_html($value);

        $show_cite = filter_var($atts['show_cite'], FILTER_VALIDATE_BOOLEAN);
        if ($show_cite && !empty($row->bluebook_citation)) {
            $output .= ' <span class="khc-indexed-cite">(' . esc_html($row->bluebook_citation) . ')</span>';
        }

        return $output;
    }

    /**
     * Admin menu.
     */
    public function register_admin_pages()
    {
        add_menu_page(
            __('Indexed Numbers', 'khc-indexed-numbers'),
            __('Indexed Numbers', 'khc-indexed-numbers'),
            'manage_options',
            'khc-indexed-registry',
            [$this, 'render_registry_page'],
            'dashicons-editor-table',
            65
        );

        add_submenu_page(
            'khc-indexed-registry',
            __('Pending Updates', 'khc-indexed-numbers'),
            __('Pending Updates', 'khc-indexed-numbers'),
            'manage_options',
            'khc-indexed-number-updates',
            [$this, 'render_pending_updates_page']
        );
        add_submenu_page(
            'khc-indexed-registry',
            __('AI Debug Log', 'khc-indexed-numbers'),
            __('AI Debug Log', 'khc-indexed-numbers'),
            'manage_options',
            'khc-indexed-ai-log',
            [$this, 'render_ai_log_page']
        );
    }

    public function render_registry_page()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 'Unauthorized', 403);
        }

        global $wpdb;

        $table = $this->numbers_table; // should be something like $wpdb->prefix . 'khc_indexed_numbers'

        // For editing an existing record
        $edit_id = isset($_GET['edit']) ? absint($_GET['edit']) : 0;
        $edit_item = null;

        if ($edit_id) {
            $edit_item = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $edit_id),
                ARRAY_A
            );
        }

        // Fetch all items for the list table
        $items = $wpdb->get_results("SELECT * FROM {$table} ORDER BY family, `key`", ARRAY_A);

        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Indexed Numbers Registry', 'khc-indexed-numbers'); ?></h1>

            <?php if (isset($_GET['updated'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Indexed number saved.', 'khc-indexed-numbers'); ?></p>
                </div>
            <?php endif; ?>

            <?php if (isset($_GET['deleted'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Indexed number deleted.', 'khc-indexed-numbers'); ?></p>
                </div>
            <?php endif; ?>

            <h2><?php echo $edit_item ? esc_html__('Edit Indexed Number', 'khc-indexed-numbers') : esc_html__('Add New Indexed Number', 'khc-indexed-numbers'); ?>
            </h2>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
                style="max-width:900px; background:#fff; padding:20px; border:1px solid #ddd; margin-bottom:30px;">
                <?php wp_nonce_field('khc_save_indexed_number'); ?>
                <input type="hidden" name="action" value="khc_save_indexed_number" />
                <?php if ($edit_item): ?>
                    <input type="hidden" name="id" value="<?php echo esc_attr($edit_item['id']); ?>" />
                <?php endif; ?>

                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="khc_key"><?php esc_html_e('Key', 'khc-indexed-numbers'); ?></label></th>
                            <td>
                                <input name="key" type="text" id="khc_key" class="regular-text" required
                                    value="<?php echo esc_attr($edit_item['key'] ?? ''); ?>" />
                                <p class="description">Internal identifier, e.g. <code>ACA_4980H_A_PENALTY_ANNUAL</code>.</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_family"><?php esc_html_e('Family', 'khc-indexed-numbers'); ?></label></th>
                            <td>
                                <input name="family" type="text" id="khc_family" class="regular-text"
                                    value="<?php echo esc_attr($edit_item['family'] ?? ''); ?>" />
                                <p class="description">Logical grouping, e.g. <code>ACA_PENALTIES</code>, <code>HSA</code>,
                                    <code>PCORI</code>.
                                </p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_description"><?php esc_html_e('Description', 'khc-indexed-numbers'); ?></label>
                            </th>
                            <td>
                                <textarea name="description" id="khc_description" class="large-text" rows="3"><?php
                                echo esc_textarea($edit_item['description'] ?? '');
                                ?></textarea>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_current_value"><?php esc_html_e('Current Value', 'khc-indexed-numbers'); ?></label>
                            </th>
                            <td>
                                <input name="current_value" type="text" id="khc_current_value" class="small-text"
                                    value="<?php echo esc_attr($edit_item['current_value'] ?? ''); ?>" />
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label for="khc_unit"><?php esc_html_e('Unit', 'khc-indexed-numbers'); ?></label>
                            </th>
                            <td>
                                <select name="unit" id="khc_unit">
                                    <?php
                                    $unit = $edit_item['unit'] ?? 'number';
                                    ?>
                                    <option value="number" <?php selected($unit, 'number'); ?>>number</option>
                                    <option value="$" <?php selected($unit, '$'); ?>>$</option>
                                    <option value="%" <?php selected($unit, '%'); ?>>%</option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_effective_period"><?php esc_html_e('Effective Period', 'khc-indexed-numbers'); ?></label>
                            </th>
                            <td>
                                <select name="effective_period" id="khc_effective_period">
                                    <?php
                                    $eff = $edit_item['effective_period'] ?? 'tax_year';
                                    ?>
                                    <option value="tax_year" <?php selected($eff, 'tax_year'); ?>>tax_year</option>
                                    <option value="plan_year" <?php selected($eff, 'plan_year'); ?>>plan_year</option>
                                    <option value="calendar_year" <?php selected($eff, 'calendar_year'); ?>>calendar_year
                                    </option>
                                    <option value="other" <?php selected($eff, 'other'); ?>>other</option>
                                </select>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_effective_year"><?php esc_html_e('Effective Year', 'khc-indexed-numbers'); ?></label>
                            </th>
                            <td>
                                <input name="effective_year" type="number" id="khc_effective_year" class="small-text"
                                    value="<?php echo esc_attr($edit_item['effective_year'] ?? ''); ?>" />
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_guidance_type"><?php esc_html_e('Guidance Type', 'khc-indexed-numbers'); ?></label>
                            </th>
                            <td>
                                <input name="guidance_type" type="text" id="khc_guidance_type" class="regular-text"
                                    value="<?php echo esc_attr($edit_item['guidance_type'] ?? ''); ?>" />
                                <p class="description">e.g. Notice, Revenue Procedure, FAQ, Announcement.</p>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_bluebook_citation"><?php esc_html_e('Bluebook Citation', 'khc-indexed-numbers'); ?></label>
                            </th>
                            <td>
                                <input name="bluebook_citation" type="text" id="khc_bluebook_citation" class="large-text"
                                    value="<?php echo esc_attr($edit_item['bluebook_citation'] ?? ''); ?>" />
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_source_url"><?php esc_html_e('Source URL', 'khc-indexed-numbers'); ?></label></th>
                            <td>
                                <input name="source_url" type="url" id="khc_source_url" class="large-text"
                                    value="<?php echo esc_attr($edit_item['source_url'] ?? ''); ?>" />
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_notes"><?php esc_html_e('Internal Notes', 'khc-indexed-numbers'); ?></label></th>
                            <td>
                                <textarea name="notes" id="khc_notes" class="large-text" rows="3"><?php
                                echo esc_textarea($edit_item['notes'] ?? '');
                                ?></textarea>
                            </td>
                        </tr>

                        <tr>
                            <th scope="row"><label
                                    for="khc_status"><?php esc_html_e('Status', 'khc-indexed-numbers'); ?></label></th>
                            <td>
                                <?php $status = $edit_item['status'] ?? 'active'; ?>
                                <select name="status" id="khc_status">
                                    <option value="active" <?php selected($status, 'active'); ?>>active</option>
                                    <option value="deprecated" <?php selected($status, 'deprecated'); ?>>deprecated</option>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <?php submit_button($edit_item ? __('Update Indexed Number', 'khc-indexed-numbers') : __('Add Indexed Number', 'khc-indexed-numbers')); ?>
            </form>

            <h2><?php esc_html_e('Existing Indexed Numbers', 'khc-indexed-numbers'); ?></h2>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Key', 'khc-indexed-numbers'); ?></th>
                        <th><?php esc_html_e('Family', 'khc-indexed-numbers'); ?></th>
                        <th><?php esc_html_e('Description', 'khc-indexed-numbers'); ?></th>
                        <th><?php esc_html_e('Value', 'khc-indexed-numbers'); ?></th>
                        <th><?php esc_html_e('Year', 'khc-indexed-numbers'); ?></th>
                        <th><?php esc_html_e('Status', 'khc-indexed-numbers'); ?></th>
                        <th><?php esc_html_e('Actions', 'khc-indexed-numbers'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="7"><?php esc_html_e('No indexed numbers found.', 'khc-indexed-numbers'); ?></td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><code><?php echo esc_html($item['key']); ?></code></td>
                                <td><?php echo esc_html($item['family']); ?></td>
                                <td><?php echo esc_html($item['description']); ?></td>
                                <td>
                                    <?php
                                    $display_value = $item['current_value'];
                                    if ('$' === $item['unit']) {
                                        $display_value = '$' . $display_value;
                                    } elseif ('%' === $item['unit']) {
                                        $display_value = $display_value . '%';
                                    }
                                    echo esc_html($display_value);
                                    ?>
                                </td>
                                <td><?php echo esc_html($item['effective_year']); ?></td>
                                <td><?php echo esc_html($item['status']); ?></td>
                                <td>
                                    <?php
                                    $edit_url = add_query_arg(
                                        [
                                            'page' => 'khc-indexed-registry',
                                            'edit' => $item['id'],
                                        ],
                                        admin_url('admin.php')
                                    );

                                    $delete_url = wp_nonce_url(
                                        add_query_arg(
                                            [
                                                'action' => 'khc_delete_indexed_number',
                                                'id' => $item['id'],
                                            ],
                                            admin_url('admin-post.php')
                                        ),
                                        'khc_delete_indexed_number_' . $item['id']
                                    );
                                    ?>
                                    <a href="<?php echo esc_url($edit_url); ?>"><?php esc_html_e('Edit', 'khc-indexed-numbers'); ?></a>
                                    |
                                    <a href="<?php echo esc_url($delete_url); ?>"
                                        onclick="return confirm('Delete this indexed number? This cannot be undone.');"><?php esc_html_e('Delete', 'khc-indexed-numbers'); ?></a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function handle_save_indexed_number()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 'Unauthorized', 403);
        }

        check_admin_referer('khc_save_indexed_number');

        global $wpdb;
        $table = $this->numbers_table;

        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;

        $data = [
            'key' => sanitize_text_field($_POST['key'] ?? ''),
            'family' => sanitize_text_field($_POST['family'] ?? ''),
            'description' => wp_kses_post($_POST['description'] ?? ''),
            'current_value' => (float) ($_POST['current_value'] ?? 0),
            'unit' => in_array($_POST['unit'] ?? 'number', ['$', '%', 'number'], true) ? $_POST['unit'] : 'number',
            'effective_period' => sanitize_text_field($_POST['effective_period'] ?? 'tax_year'),
            'effective_year' => (int) ($_POST['effective_year'] ?? 0),
            'guidance_type' => sanitize_text_field($_POST['guidance_type'] ?? ''),
            'bluebook_citation' => sanitize_text_field($_POST['bluebook_citation'] ?? ''),
            'source_url' => esc_url_raw($_POST['source_url'] ?? ''),
            'notes' => wp_kses_post($_POST['notes'] ?? ''),
            'status' => in_array($_POST['status'] ?? 'active', ['active', 'deprecated'], true) ? $_POST['status'] : 'active',
        ];

        if ($id) {
            $wpdb->update(
                $table,
                $data,
                ['id' => $id],
                [
                    '%s',
                    '%s',
                    '%s',
                    '%f',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                ],
                ['%d']
            );
        } else {
            $wpdb->insert(
                $table,
                $data,
                [
                    '%s',
                    '%s',
                    '%s',
                    '%f',
                    '%s',
                    '%s',
                    '%d',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                    '%s',
                ]
            );
        }

        wp_redirect(
            add_query_arg(
                [
                    'page' => 'khc-indexed-registry',
                    'updated' => 1,
                ],
                admin_url('admin.php')
            )
        );
        exit;
    }

    public function handle_delete_indexed_number()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 'Unauthorized', 403);
        }

        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;

        if (!$id) {
            wp_redirect(
                add_query_arg(
                    ['page' => 'khc-indexed-registry'],
                    admin_url('admin.php')
                )
            );
            exit;
        }

        check_admin_referer('khc_delete_indexed_number_' . $id);

        global $wpdb;
        $table = $this->numbers_table;

        $wpdb->delete($table, ['id' => $id], ['%d']);

        wp_redirect(
            add_query_arg(
                [
                    'page' => 'khc-indexed-registry',
                    'deleted' => 1,
                ],
                admin_url('admin.php')
            )
        );
        exit;
    }


    public function render_ai_log_page()
    {
        echo '<div class="wrap"><h1>KHC Indexed Numbers – AI Debug Log</h1>';

        if (current_user_can('manage_options')) {
            // Optional message if redirected after a run
            if (isset($_GET['khc_ai_ran'])) {
                echo '<div class="notice notice-success is-dismissible"><p>AI check has run. See details below.</p></div>';
            }

            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin-bottom:1em;">';
            wp_nonce_field('khc_run_ai_check');
            echo '<input type="hidden" name="action" value="khc_run_ai_check" />';
            submit_button(
                __('Run AI Check Now', 'khc-indexed-numbers'),
                'primary',
                'submit',
                false
            );
            echo '</form>';
        }

        $log = get_option('khc_indexed_last_ai_log');

        if (!$log) {
            echo '<p>No AI log data found yet.</p></div>';
            return;
        }

        echo '<p><strong>Last run:</strong> ' . esc_html($log['ran_at'] ?? '') . '</p>';

        if (!empty($log['http_status'])) {
            echo '<p><strong>HTTP Status:</strong> ' . esc_html($log['http_status']) . '</p>';
        }

        if (!empty($log['error'])) {
            echo '<p><strong>Error:</strong> <code>' . esc_html($log['error']) . '</code></p>';
        }

        echo '<h2>Items Sent to AI</h2>';
        echo '<pre>' . esc_html(print_r($log['items_input'] ?? [], true)) . '</pre>';

        echo '<h2>Request Payload (sanitized)</h2>';
        echo '<pre>' . esc_html(print_r($log['request_payload'] ?? [], true)) . '</pre>';

        echo '<h2>Raw Response Body</h2>';
        echo '<pre>' . esc_html($log['raw_body'] ?? '') . '</pre>';

        echo '<h2>Raw Extracted Content (for JSON decode)</h2>';
        echo '<pre>' . esc_html($log['raw_content'] ?? '') . '</pre>';

        echo '<h2>Decoded Response</h2>';
        echo '<pre>' . esc_html(print_r($log['decoded'] ?? [], true)) . '</pre>';

        echo '</div>';
    }




    /**
     * Simple placeholder for main numbers page (we'll flesh it out later).
     */
    public function render_numbers_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Indexed Numbers', 'khc-indexed-numbers') . '</h1>';
        echo '<p>This page will list and manage your indexed numbers (HSA limits, ACA affordability %, etc.).</p>';
        echo '<p>For now, you can insert rows directly into the <code>' . esc_html($this->numbers_table) . '</code> table or we can later add a full CRUD UI here.</p>';
        echo '</div>';
    }

    /**
     * Placeholder for pending updates page.
     * Next step: query pending updates and show Approve / Reject actions.
     */
    function render_pending_updates_page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        global $wpdb;

        // Pull pending updates
        $pending_updates = $wpdb->get_results(
            "SELECT * FROM {$this->updates_table} WHERE status = 'pending' ORDER BY created_at DESC"
        );

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('AI-Flagged Indexed Numbers', 'khc-indexed-numbers') . '</h1>';

        // Show result notices from actions
        if (isset($_GET['khc_msg'])) {
            $msg = sanitize_text_field(wp_unslash($_GET['khc_msg']));
            if ('approved' === $msg) {
                // (We don’t really “approve” changes anymore, but keep for backward compatibility.)
                echo '<div class="notice notice-success is-dismissible"><p>Update marked approved.</p></div>';
            } elseif ('rejected' === $msg) {
                echo '<div class="notice notice-success is-dismissible"><p>Flag marked as reviewed.</p></div>';
            } elseif ('not_found' === $msg) {
                echo '<div class="notice notice-error is-dismissible"><p>Update not found or already processed.</p></div>';
            }
        }

        if (empty($pending_updates)) {
            echo '<div class="notice notice-success is-dismissible"><p>';
            echo esc_html__('AI does not currently suspect any indexed values to be outdated. You can run a fresh AI check from the main Indexed Numbers page.', 'khc-indexed-numbers');
            echo '</p></div>';
            echo '</div>';
            return;
        }

        // Build map of current live rows by key for easy lookup
        $keys = array_unique(
            array_map(
                static function ($row) {
                    return $row->indexed_key;
                },
                $pending_updates
            )
        );

        $current_map = [];

        if (!empty($keys)) {
            // Build a proper IN (...) clause and prepare with variadic args.
            $placeholders = implode(',', array_fill(0, count($keys), '%s'));

            // Prepare the full SQL with all keys.
            $sql = $wpdb->prepare(
                "SELECT * FROM {$this->numbers_table} WHERE `key` IN ($placeholders)",
                ...$keys
            );

            // Use ARRAY_A and manually key by `key` (not by id).
            $rows = $wpdb->get_results($sql, ARRAY_A);

            if ($rows) {
                foreach ($rows as $row) {
                    if (!empty($row['key'])) {
                        $current_map[$row['key']] = (object) $row;
                    }
                }
            }
        }


        echo '<p>';
        echo esc_html__('These entries were flagged by AI as likely outdated. Review the citations and sources, then either edit the indexed number or mark the flag as reviewed.', 'khc-indexed-numbers');
        echo '</p>';

        echo '<table class="widefat fixed striped">';
        echo '<thead>';
        echo '<tr>';
        echo '<th>' . esc_html__('Key', 'khc-indexed-numbers') . '</th>';
        echo '<th>' . esc_html__('Description', 'khc-indexed-numbers') . '</th>';
        echo '<th>' . esc_html__('Current Value / Year', 'khc-indexed-numbers') . '</th>';
        echo '<th>' . esc_html__('AI Citation & Source', 'khc-indexed-numbers') . '</th>';
        echo '<th>' . esc_html__('AI Notes', 'khc-indexed-numbers') . '</th>';
        echo '<th>' . esc_html__('Actions', 'khc-indexed-numbers') . '</th>';
        echo '</tr>';
        echo '</thead>';
        echo '<tbody>';

        foreach ($pending_updates as $update) {
            $key = $update->indexed_key;
            $current_row = isset($current_map[$key]) ? $current_map[$key] : null;

            echo '<tr>';

            // Key
            echo '<td><code>' . esc_html($key) . '</code></td>';

            // Description (from live table, if available)
            echo '<td>';
            if ($current_row && !empty($current_row->description)) {
                echo esc_html($current_row->description);
            } else {
                echo '<em>No description found for this key.</em>';
            }
            echo '</td>';

            // Current value & year
            echo '<td>';
            if ($current_row) {
                $unit = $current_row->unit;
                $value = (float) $current_row->current_value;

                if ('$' === $unit) {
                    $value_display = '$' . number_format($value, 0);
                } elseif ('%' === $unit) {
                    $value_display = rtrim(rtrim(number_format($value, 2), '0'), '.') . '%';
                } else {
                    $value_display = $value;
                }

                echo '<strong>Value:</strong> ' . esc_html($value_display) . '<br>';
                echo '<strong>Effective year:</strong> ' . esc_html($current_row->effective_year);
            } else {
                // Fallback to stored old_value/year if live row missing
                $unit = $update->unit;
                $value = (float) $update->old_value;

                if ('$' === $unit) {
                    $value_display = '$' . number_format($value, 0);
                } elseif ('%' === $unit) {
                    $value_display = rtrim(rtrim(number_format($value, 2), '0'), '.') . '%';
                } else {
                    $value_display = $value;
                }

                echo '<strong>Value:</strong> ' . esc_html($value_display) . '<br>';
                echo '<strong>Effective year:</strong> ' . esc_html($update->old_effective_year);
            }
            echo '</td>';

            // AI Citation & Source (prefer AI-suggested new_* fields, then fall back to old/live)
            echo '<td>';
            $citation = !empty($update->new_bluebook_citation)
                ? $update->new_bluebook_citation
                : (!empty($update->old_bluebook_citation) ? $update->old_bluebook_citation : ($current_row->bluebook_citation ?? ''));

            $source_url = !empty($update->new_source_url)
                ? $update->new_source_url
                : (!empty($update->old_source_url) ? $update->old_source_url : ($current_row->source_url ?? ''));

            if (!empty($citation)) {
                echo '<strong>Citation:</strong> ' . esc_html($citation) . '<br>';
            }

            if (!empty($source_url)) {
                $url = esc_url($source_url);
                echo '<strong>Source:</strong> <a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>';
            }
            echo '</td>';

            // Notes (AI explanation etc.)
            echo '<td>';
            if (!empty($update->notes)) {
                echo wp_kses_post(nl2br(esc_html($update->notes)));
            } else {
                echo '<em>No notes provided.</em>';
            }
            echo '</td>';

            // Actions
            echo '<td>';

            // 1) Link to edit the underlying indexed number (if it still exists)
            if ($current_row && !empty($current_row->id)) {
                $edit_url = add_query_arg(
                    [
                        'page' => 'khc-indexed-registry',
                        'edit' => $current_row->id,
                    ],
                    admin_url('admin.php')
                );

                echo '<p><a href="' . esc_url($edit_url) . '" class="button">' .
                    esc_html__('Edit indexed number', 'khc-indexed-numbers') .
                    '</a></p>';
            } else {
                echo '<p><em>Indexed number no longer exists in the registry.</em></p>';
            }

            // 2) Form to mark the flag as reviewed / current is correct
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="khc_reject_indexed_update" />';
            echo '<input type="hidden" name="update_id" value="' . esc_attr($update->id) . '" />';
            wp_nonce_field('khc_reject_update');
            echo '<textarea name="decision_note" rows="2" style="width:100%;" placeholder="Optional note (e.g., \'Verified current value against IRS notice.\')"></textarea>';
            echo '<p><button type="submit" class="button button-secondary">' .
                esc_html__('Mark as reviewed (current is correct)', 'khc-indexed-numbers') .
                '</button></p>';
            echo '</form>';

            echo '</td>';

            echo '</tr>';
        }

        echo '</tbody>';
        echo '</table>';
        echo '</div>';
    }


    /**
     * Admin notice for pending updates count.
     */
    public function admin_pending_notice()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        global $wpdb;
        $count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->updates_table} WHERE status = 'pending'"
        );

        if ($count <= 0) {
            return;
        }

        $url = admin_url('admin.php?page=khc-indexed-number-updates');
        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <?php
                printf(
                    wp_kses_post(
                        'There are <strong>%d</strong> pending indexed-number updates. <a href="%s">Review them now</a>.'
                    ),
                    $count,
                    esc_url($url)
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Handle approve update (stub).
     */
    public function handle_approve_update()
    {
        if (!current_user_can('manage_options') || !check_admin_referer('khc_approve_update')) {
            wp_die('Unauthorized');
        }

        if (!isset($_POST['update_id'])) {
            wp_redirect(admin_url('admin.php?page=khc-indexed-number-updates&khc_msg=not_found'));
            exit;
        }

        global $wpdb;

        $updates_table = $this->updates_table;
        $numbers_table = $this->numbers_table;

        $update_id = (int) $_POST['update_id'];
        $decision_note = isset($_POST['decision_note']) ? sanitize_textarea_field(wp_unslash($_POST['decision_note'])) : '';

        // Fetch the update row (must be pending)
        $update = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$updates_table} WHERE id = %d AND status = 'pending'",
                $update_id
            )
        );

        if (!$update) {
            wp_redirect(admin_url('admin.php?page=khc-indexed-number-updates&khc_msg=not_found'));
            exit;
        }

        // Fetch the corresponding live row
        $current_row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$numbers_table} WHERE `key` = %s LIMIT 1",
                $update->indexed_key
            )
        );

        if (!$current_row) {
            // If for some reason the live row is missing, you might choose to insert it instead.
            // For now, just mark this update rejected with a note.
            $wpdb->update(
                $updates_table,
                [
                    'status' => 'rejected',
                    'decided_at' => current_time('mysql'),
                    'decided_by' => get_current_user_id(),
                    'decision_note' => $decision_note . ' (Auto-rejected: no live row found.)',
                ],
                ['id' => $update_id],
                ['%s', '%s', '%d', '%s'],
                ['%d']
            );

            wp_redirect(admin_url('admin.php?page=khc-indexed-number-updates&khc_msg=not_found'));
            exit;
        }

        // Update the live numbers table with the new values
        $wpdb->update(
            $numbers_table,
            [
                'current_value' => $update->new_value,
                'effective_year' => $update->new_effective_year,
                'bluebook_citation' => $update->new_bluebook_citation,
                'source_url' => $update->new_source_url,
                'guidance_type' => $update->guidance_type,
                'last_checked' => current_time('mysql'),
                'last_updated' => current_time('mysql'),
            ],
            ['key' => $update->indexed_key],
            ['%f', '%d', '%s', '%s', '%s', '%s', '%s'],
            ['%s']
        );

        // Mark the update row as approved
        $wpdb->update(
            $updates_table,
            [
                'status' => 'approved',
                'decided_at' => current_time('mysql'),
                'decided_by' => get_current_user_id(),
                'decision_note' => $decision_note,
            ],
            ['id' => $update_id],
            ['%s', '%s', '%d', '%s'],
            ['%d']
        );

        wp_redirect(admin_url('admin.php?page=khc-indexed-number-updates&khc_msg=approved'));
        exit;
    }

    public function handle_reject_update()
    {
        if (!current_user_can('manage_options') || !check_admin_referer('khc_reject_update')) {
            wp_die('Unauthorized');
        }

        if (!isset($_POST['update_id'])) {
            wp_redirect(admin_url('admin.php?page=khc-indexed-number-updates&khc_msg=not_found'));
            exit;
        }

        global $wpdb;

        $updates_table = $this->updates_table;
        $update_id = (int) $_POST['update_id'];
        $decision_note = isset($_POST['decision_note']) ? sanitize_textarea_field(wp_unslash($_POST['decision_note'])) : '';

        // Only allow rejecting pending updates
        $update = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$updates_table} WHERE id = %d AND status = 'pending'",
                $update_id
            )
        );

        if (!$update) {
            wp_redirect(admin_url('admin.php?page=khc-indexed-number-updates&khc_msg=not_found'));
            exit;
        }

        $wpdb->update(
            $updates_table,
            [
                'status' => 'rejected',
                'decided_at' => current_time('mysql'),
                'decided_by' => get_current_user_id(),
                'decision_note' => $decision_note,
            ],
            ['id' => $update_id],
            ['%s', '%s', '%d', '%s'],
            ['%d']
        );

        wp_redirect(admin_url('admin.php?page=khc-indexed-number-updates&khc_msg=rejected'));
        exit;
    }

    /**
     * Call OpenAI (Responses API) to review indexed numbers for possible outdated values.
     *
     * IMPORTANT: This version NEVER asks the model to propose numeric updates.
     * It ONLY flags suspected_outdated, returns confidence, notes, and best-guess citations/URLs.
     *
     * @param array $items Array of current items, each with keys like:
     *                     key, description, family, current_value, unit,
     *                     effective_period, effective_year, bluebook_citation, source_url.
     * @return array|null  Decoded JSON object with 'items' or null on failure.
     */
    protected function call_openai_for_indexed_updates(array $items)
    {
        // Prefer a constant (for wp-config.php), fall back to an option if present.
        $api_key = '';

        if (defined('KHC_OPENAI_API_KEY') && KHC_OPENAI_API_KEY) {
            $api_key = KHC_OPENAI_API_KEY;
        } else {
            $api_key = get_option('khc_indexed_openai_api_key', '');
        }

        // Prepare base log structure early so we always store something useful.
        $log_data = [
            'ran_at' => current_time('mysql'),
            'items_input' => $items,
            'request_payload' => null,
            'raw_body' => null,
            'raw_content' => null,
            'decoded' => null,
            'error' => null,
            'http_status' => null,
        ];

        if (empty($api_key)) {
            $log_data['error'] = 'No OpenAI API key configured (checked KHC_OPENAI_API_KEY and khc_indexed_openai_api_key option).';
            update_option('khc_indexed_last_ai_log', $log_data);
            return null;
        }

        if (empty($items)) {
            $log_data['error'] = 'No items passed to call_openai_for_indexed_updates.';
            update_option('khc_indexed_last_ai_log', $log_data);
            return null;
        }

        $system_instructions = <<<EOT
You are an expert ERISA/ACA/FSA/HSA legal research assistant helping maintain a registry
of indexed numeric compliance values for a WordPress knowledge base (ACA affordability
safe harbors, §4980H penalties, HSA limits, PCORI fees, etc.).

You are given the CURRENT registry entries with fields like:
- key
- family
- description
- current_value
- unit ("$", "%", "number")
- effective_period
- effective_year
- guidance_type
- bluebook_citation
- source_url

Your job is to HELP HUMANS DECIDE what to review — NOT to calculate or propose new numeric values.

For EACH item, you MUST:

- Decide whether the current_value is LIKELY still correct vs suspected outdated,
  using your training data and, when helpful, targeted web_search calls to official
  sources such as irs.gov, treasury.gov, dol.gov, cms.gov, etc.
- Provide:
  - suspected_outdated: true or false (JSON boolean, not 0/1)
  - confidence: your probability (0.0–1.0) that your suspected_outdated flag is correct
  - notes: a short explanation (e.g., last known guidance / years, any ambiguity, etc.)
  - guidance_type: your best-guess current primary guidance type ("Notice",
    "Revenue Procedure", "FAQ", "Announcement", etc.), or null if unclear
  - bluebook_citation: your best-guess current primary citation (or null if unclear)
  - source_url: the single most plausible official page where a HUMAN should verify
    the number (or null if unclear)

STRICT PROHIBITIONS:
- You are NOT allowed to propose updated numeric values.
- You MUST NOT include any fields named "changed", "new_value", or "effective_year" in your output.
- Never invent specific dollar amounts or percentages. Your role is to flag and cite,
  not to substitute human legal review.

Response format:
You MUST return ONLY a single JSON object with an "items" array, like:

{
  "items": [
    {
      "key": "SAME_KEY_AS_INPUT",
      "suspected_outdated": true or false,
      "guidance_type": "Notice" | "Revenue Procedure" | "FAQ" | "Announcement" | null,
      "bluebook_citation": string or null,
      "source_url": string or null,
      "confidence": number between 0 and 1,
      "notes": string
    },
    ...
  ]
}

Rules:
- Always keep "key" EXACTLY the same as the input key.
- If you strongly suspect a value is outdated but cannot confirm a new number,
  set suspected_outdated=true and explain where a human should look.
- If you believe the current value is still correct, set suspected_outdated=false
  and explain why (e.g. "no newer guidance found beyond Notice XXXX; last update was 2024").
- Use web_search tools when appropriate, but do not quote or compute specific numeric updates.
- You MUST output valid JSON only. No surrounding prose, no markdown, no backticks.
EOT;


        $current_year = (int) gmdate('Y');
        $items_json = wp_json_encode($items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $user_prompt = <<<EOT
You are checking whether the following registry of indexed compliance numbers
(mainly ACA, HSA, PCORI, §4980H, etc.) is up to date as of approximately {$current_year}.

Here is the JSON array of registry items to review:

{$items_json}

For each item, return an object with these fields ONLY:

- key: SAME key as the input
- suspected_outdated: true or false (JSON boolean)
- guidance_type: "Notice", "Revenue Procedure", "FAQ", "Announcement", or null
- bluebook_citation: best-guess Bluebook-style citation string, or null
- source_url: URL of the single most plausible OFFICIAL source page to verify the value, or null
- confidence: number from 0.0 to 1.0 (probability your suspected_outdated flag is correct)
- notes: short explanation of your reasoning and where a human should double-check if needed

Respond ONLY with a single JSON object like:

{
  "items": [
    {
      "key": "ACA_4980H_A_PENALTY_ANNUAL",
      "suspected_outdated": true,
      "guidance_type": "Notice",
      "bluebook_citation": "IRS Notice 20XX-YY, 20XX-ZZ I.R.B. N",
      "source_url": "https://www.irs.gov/affordable-care-act/employers/questions-and-answers-on-employer-shared-responsibility-provisions-under-the-affordable-care-act",
      "confidence": 0.82,
      "notes": "Later IRS guidance suggests this penalty was updated after the effective_year in your registry. Human should confirm exact current dollar amount."
    },
    {
      "key": "PCORI_FEE_PER_COVERED_LIFE",
      "suspected_outdated": false,
      "guidance_type": "FAQ",
      "bluebook_citation": "Patient-Centered Outcomes Research Trust Fund Fee: Questions and Answers, IRS (updated 20XX)",
      "source_url": "https://www.irs.gov/affordable-care-act/patient-centered-outcomes-research-trust-fund-fee-questions-and-answers",
      "confidence": 0.76,
      "notes": "No newer guidance found beyond the last update date in your registry."
    }
  ]
}

No explanation outside this JSON object.
EOT;


        // Build the Responses API payload with web_search tool enabled.
        $payload = [
            'model' => 'gpt-5.2', // or 'gpt-5.2' if you prefer the alias
            'instructions' => $system_instructions,
            // Single string input is fine for the Responses API
            'input' => $user_prompt,
            'tools' => [
                [
                    'type' => 'web_search',
                ],
            ],
            'tool_choice' => 'auto',
            'max_output_tokens' => 4000,
            'temperature' => 0.1,
            'store' => false,
            'metadata' => [
                'plugin' => 'khc-indexed-numbers',
                'purpose' => 'check_indexed_numbers',
            ],
        ];


        $log_data['request_payload'] = $payload;

        $args = [
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'Content-Type' => 'application/json',
            ],
            'body' => wp_json_encode($payload),
            'timeout' => 60,
        ];

        $response = wp_remote_post('https://api.openai.com/v1/responses', $args);

        if (is_wp_error($response)) {
            $log_data['error'] = 'WP HTTP error: ' . $response->get_error_message();
            update_option('khc_indexed_last_ai_log', $log_data);
            return null;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        $log_data['http_status'] = $status_code;
        $log_data['raw_body'] = $body;

        if (200 !== $status_code || empty($body)) {
            $log_data['error'] = 'Non-200 response from OpenAI or empty body.';
            update_option('khc_indexed_last_ai_log', $log_data);
            return null;
        }

        $data = json_decode($body, true);

        if (null === $data) {
            $log_data['error'] = 'Failed to json_decode OpenAI response body.';
            update_option('khc_indexed_last_ai_log', $log_data);
            return null;
        }

        // ---- Extract the model's textual JSON output ----
        $content_text = null;

        // 1) Preferred: top-level output_text helper
        if (isset($data['output_text'])) {
            if (is_string($data['output_text'])) {
                $content_text = $data['output_text'];
            } elseif (is_array($data['output_text'])) {
                if (isset($data['output_text']['value']) && is_string($data['output_text']['value'])) {
                    $content_text = $data['output_text']['value'];
                } elseif (isset($data['output_text']['text']) && is_string($data['output_text']['text'])) {
                    $content_text = $data['output_text']['text'];
                }
            }
        }

        // 2) Fallback: inspect `output` array for message or output_text types
        if (null === $content_text && isset($data['output']) && is_array($data['output'])) {
            foreach ($data['output'] as $item) {
                // a) "message" with nested content blocks
                if (
                    isset($item['type'], $item['content'])
                    && 'message' === $item['type']
                    && is_array($item['content'])
                ) {
                    foreach ($item['content'] as $block) {
                        if (isset($block['type']) && 'output_text' === $block['type']) {
                            if (isset($block['text']) && is_string($block['text'])) {
                                $content_text = $block['text'];
                                break 2;
                            }
                            if (isset($block['output_text']['text']) && is_string($block['output_text']['text'])) {
                                $content_text = $block['output_text']['text'];
                                break 2;
                            }
                        }
                        if (isset($block['text']) && is_string($block['text'])) {
                            $content_text = $block['text'];
                            break 2;
                        }
                    }
                }

                // b) Direct output_text type at top level of item
                if (
                    isset($item['type'], $item['output_text'])
                    && 'output_text' === $item['type']
                    && is_array($item['output_text'])
                    && isset($item['output_text']['value'])
                    && is_string($item['output_text']['value'])
                ) {
                    $content_text = $item['output_text']['value'];
                    break;
                }
            }
        }

        // 3) Final fallback: any top-level "text" field
        if (null === $content_text && isset($data['text']) && is_string($data['text'])) {
            $content_text = $data['text'];
        }

        $log_data['raw_content'] = $content_text;

        if (empty($content_text)) {
            $log_data['error'] = 'Could not locate textual content (output_text/text) in OpenAI response.';
            update_option('khc_indexed_last_ai_log', $log_data);
            return null;
        }

        // Decode JSON text returned by the model
        $decoded = json_decode($content_text, true);

        if (null === $decoded || !isset($decoded['items']) || !is_array($decoded['items'])) {
            $log_data['decoded'] = $decoded;
            $log_data['error'] = 'Decoded content is not a JSON object with an "items" array.';
            update_option('khc_indexed_last_ai_log', $log_data);
            return null;
        }

        $log_data['decoded'] = $decoded;
        update_option('khc_indexed_last_ai_log', $log_data);

        // Return full decoded object so caller can use decoded['items'].
        return $decoded;
    }


    /**
     * Manual AI run via admin-post action.
     *
     * This lets you click a button in WP Admin instead of using the ?run_khc_indexed_cron=1 URL.
     */
    public function handle_manual_ai_run()
    {
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 'Unauthorized', 403);
        }

        check_admin_referer('khc_run_ai_check');

        // Run the same logic WP-Cron would run
        $this->run_indexed_number_updates();

        // After running, send the admin to the AI Debug Log so you can see results immediately.
        wp_redirect(
            admin_url('admin.php?page=khc-indexed-ai-log&khc_ai_ran=1')
        );
        exit;
    }


    function run_indexed_number_updates()
    {
        global $wpdb;

        // If no API key, bail early.
        if (!defined('KHC_OPENAI_API_KEY') || !KHC_OPENAI_API_KEY) {
            return;
        }

        // Fetch active indexed numbers from the main registry table.
        $rows = $wpdb->get_results(
            "SELECT * FROM {$this->numbers_table} WHERE status = 'active'",
            ARRAY_A
        );

        if (empty($rows)) {
            // Still log the fact that we ran, but there was nothing to send.
            update_option(
                'khc_indexed_last_ai_log',
                [
                    'timestamp' => current_time('mysql'),
                    'http_status' => null,
                    'error' => null,
                    'request_payload' => [],
                    'raw_response_body' => null,
                    'raw_extracted_content' => null,
                    'decoded_response' => null,
                ]
            );
            return;
        }

        // Build the payload for the AI and a quick lookup map by key.
        $items_for_ai = [];
        $registry_by_key = [];

        foreach ($rows as $row) {
            if (empty($row['key'])) {
                continue;
            }

            $k = $row['key'];

            $registry_by_key[$k] = $row;

            $items_for_ai[] = [
                'key' => $k,
                'description' => $row['description'],
                'family' => $row['family'],
                'current_value' => (float) $row['current_value'],
                'unit' => $row['unit'],
                'effective_period' => $row['effective_period'],
                'effective_year' => (int) $row['effective_year'],
                'guidance_type' => $row['guidance_type'],
                'bluebook_citation' => $row['bluebook_citation'],
                'source_url' => $row['source_url'],
            ];
        }

        if (empty($items_for_ai)) {
            return;
        }

        // Call OpenAI helper. This already stores a full log in khc_indexed_last_ai_log.
        $ai_result = $this->call_openai_for_indexed_updates($items_for_ai);

        if (empty($ai_result) || empty($ai_result['items']) || !is_array($ai_result['items'])) {
            // Nothing usable came back; bail.
            return;
        }

        $updates_table = $this->updates_table;

        foreach ($ai_result['items'] as $item) {
            // Defensive parsing
            if (empty($item['key'])) {
                continue;
            }

            $key = $item['key'];

            if (!isset($registry_by_key[$key])) {
                // Unknown key in response; skip.
                continue;
            }

            $registry_row = $registry_by_key[$key];

            // bool-ish flag from the model
            $suspected_outdated = !empty($item['suspected_outdated']);

            // Guidance, citation, URL, confidence, notes from the model
            $guidance_type = isset($item['guidance_type']) ? sanitize_text_field($item['guidance_type']) : '';
            $bluebook_citation = isset($item['bluebook_citation']) ? sanitize_text_field($item['bluebook_citation']) : '';
            $source_url = isset($item['source_url']) ? esc_url_raw($item['source_url']) : '';
            $confidence = isset($item['confidence']) ? (float) $item['confidence'] : null;
            $notes = isset($item['notes']) ? (string) $item['notes'] : '';

            // Prepend confidence to notes for display, if present.
            if (null !== $confidence) {
                $notes = 'Confidence: ' . $confidence . ' | ' . $notes;
            }

            if ($suspected_outdated) {
                // Create or refresh a *pending* review row for this key.

                // Try to find an existing pending row for this key.
                $existing_id = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT id FROM {$updates_table}
                     WHERE indexed_key = %s AND status = 'pending'
                     LIMIT 1",
                        $key
                    )
                );

                $data = [
                    'indexed_key' => $key,
                    // We keep old/new numeric fields equal to the current value & year,
                    // because we are no longer auto-proposing numeric changes.
                    'old_value' => (float) $registry_row['current_value'],
                    'new_value' => (float) $registry_row['current_value'],
                    'unit' => $registry_row['unit'],
                    'old_effective_year' => (int) $registry_row['effective_year'],
                    'new_effective_year' => (int) $registry_row['effective_year'],
                    'old_bluebook_citation' => $registry_row['bluebook_citation'],
                    'new_bluebook_citation' => $bluebook_citation ?: $registry_row['bluebook_citation'],
                    'old_source_url' => $registry_row['source_url'],
                    'new_source_url' => $source_url ?: $registry_row['source_url'],
                    'guidance_type' => $guidance_type,
                    'notes' => $notes,
                    'raw_ai_response' => wp_json_encode($item),
                    'status' => 'pending',
                ];

                $formats = [
                    '%s',  // indexed_key
                    '%f',  // old_value
                    '%f',  // new_value
                    '%s',  // unit
                    '%d',  // old_effective_year
                    '%d',  // new_effective_year
                    '%s',  // old_bluebook_citation
                    '%s',  // new_bluebook_citation
                    '%s',  // old_source_url
                    '%s',  // new_source_url
                    '%s',  // guidance_type
                    '%s',  // notes
                    '%s',  // raw_ai_response
                    '%s',  // status
                ];

                if ($existing_id) {
                    $wpdb->update(
                        $updates_table,
                        $data,
                        ['id' => (int) $existing_id],
                        $formats,
                        ['%d']
                    );
                } else {
                    $wpdb->insert(
                        $updates_table,
                        $data,
                        $formats
                    );
                }

                // Mark last_checked on the live registry row so you know AI looked at it.
                $wpdb->update(
                    $this->numbers_table,
                    ['last_checked' => current_time('mysql')],
                    ['key' => $key],
                    ['%s'],
                    ['%s']
                );
            } else {
                // AI does NOT currently suspect it is outdated.
                // Clean up any existing pending row for this key.
                $wpdb->delete(
                    $updates_table,
                    [
                        'indexed_key' => $key,
                        'status' => 'pending',
                    ],
                    [
                        '%s',
                        '%s',
                    ]
                );

                $wpdb->update(
                    $this->numbers_table,
                    ['last_checked' => current_time('mysql')],
                    ['key' => $key],
                    ['%s'],
                    ['%s']
                );
            }
        }
    }


}
