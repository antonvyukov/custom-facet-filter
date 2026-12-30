<?php
defined('ABSPATH') || exit;

/**
 * Handles database operations and table schema for flat facet indexing
 */
class CFF_DB {

    private string $table_name;

    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . CFF_TABLE_NAME;
    }

    public function get_table_name(): string {
        return $this->table_name;
    }

    /**
     * Create the flat index table using dbDelta
     */
    public function create_tables(): void {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();
        $table           = $this->table_name;

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT(20) UNSIGNED NOT NULL,
            facet_name VARCHAR(50) NOT NULL,
            facet_value VARCHAR(255) NOT NULL,
            facet_display_value VARCHAR(255) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY post_id (post_id),
            KEY facet_name (facet_name),
            KEY facet_lookup (facet_name, facet_value(191)),
            KEY facet_post_lookup (facet_name, post_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        // Record schema version
        update_option('cff_db_version', CFF_VERSION);
    }

    /**
     * Delete all indexed rows for a specific post
     */
    public function delete_post_index(int $post_id): int {
        global $wpdb;
        return (int) $wpdb->delete(
            $this->table_name,
            ['post_id' => $post_id],
            ['%d']
        );
    }

    /**
     * Batch insert facet index rows
     */
    public function batch_insert(array $rows): int {
        if (empty($rows)) {
            return 0;
        }

        global $wpdb;

        $placeholders = [];
        $values       = [];

        foreach ($rows as $row) {
            $placeholders[] = "(%d, %s, %s, %s)";
            $values[]       = (int) $row['post_id'];
            $values[]       = sanitize_key($row['facet_name']);
            $values[]       = sanitize_text_field((string) $row['facet_value']);
            $values[]       = sanitize_text_field((string) ($row['facet_display_value'] ?? $row['facet_value']));
        }

        $query = "INSERT INTO {$this->table_name} (post_id, facet_name, facet_value, facet_display_value) VALUES " . implode(', ', $placeholders);
        $prepared = $wpdb->prepare($query, $values);

        $result = $wpdb->query($prepared);
        return $result !== false ? (int) $result : 0;
    }

    /**
     * Truncate the index table
     */
    public function truncate_index(): void {
        global $wpdb;
        $wpdb->query("TRUNCATE TABLE {$this->table_name}");
    }

    /**
     * Get index statistics
     */
    public function get_stats(): array {
        global $wpdb;
        $total_rows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table_name}");
        $total_posts = (int) $wpdb->get_var("SELECT COUNT(DISTINCT post_id) FROM {$this->table_name}");

        return [
            'total_rows'  => $total_rows,
            'total_posts' => $total_posts,
        ];
    }

    /**
     * Get the number of distinct indexed posts for each facet.
     */
    public function get_facet_post_counts(): array {
        global $wpdb;

        $rows = $wpdb->get_results(
            "SELECT facet_name, COUNT(DISTINCT post_id) AS post_count FROM {$this->table_name} GROUP BY facet_name",
            ARRAY_A
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[sanitize_key($row['facet_name'])] = (int) $row['post_count'];
        }

        return $counts;
    }
}
