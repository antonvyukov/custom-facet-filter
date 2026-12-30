<?php
defined('ABSPATH') || exit;

/**
 * Handles automatic indexing of posts on save/delete and manual batch re-indexing
 */
class CFF_Indexer {

    private CFF_DB $db;
    private CFF_Settings $settings;

    public function __construct(CFF_DB $db, CFF_Settings $settings) {
        $this->db       = $db;
        $this->settings = $settings;

        $this->register_hooks();
    }

    private function register_hooks(): void {
        add_action('save_post', [$this, 'on_save_post'], 20, 2);
        add_action('acf/save_post', [$this, 'on_acf_save_post'], 20);
        add_action('set_object_terms', [$this, 'on_set_object_terms'], 20, 4);
        add_action('deleted_post', [$this, 'on_deleted_post'], 20, 1);

        add_action('wp_ajax_cff_reindex_batch', [$this, 'ajax_reindex_batch']);
    }

    public function on_save_post(int $post_id, $post = null): void {
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) return;

        if (!$post) $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish') {
            $this->db->delete_post_index($post_id);
            return;
        }

        $this->index_post($post_id);
    }

    public function on_set_object_terms(int $object_id, array $terms, array $tt_ids, string $taxonomy): void {
        $facets = $this->settings->get_facets();
        $relevant = false;
        foreach ($facets as $facet) {
            if ($facet['source'] === 'tax:' . $taxonomy) {
                $relevant = true;
                break;
            }
        }

        if ($relevant) {
            $this->index_post($object_id);
        }
    }

    public function on_deleted_post(int $post_id): void {
        $this->db->delete_post_index($post_id);
    }

    public function on_acf_save_post($post_id): void {
        if (is_numeric($post_id) && get_post_type((int) $post_id) === 'product') {
            $this->index_post((int) $post_id);
        }
    }

    public function index_post(int $post_id): void {
        $facets = $this->settings->get_facets();
        if (empty($facets)) return;

        $this->db->delete_post_index($post_id);
        $rows_to_insert = [];

        foreach ($facets as $facet_slug => $facet) {
            $source = $facet['source'] ?? '';

            if (($facet['ui_type'] ?? '') === 'sort') {
                continue;
            }
            if (str_starts_with($source, 'sort:')) continue;

            if (str_starts_with($source, 'tax:')) {
                $taxonomy = substr($source, 4);
                $terms = wp_get_object_terms($post_id, $taxonomy, ['fields' => 'all']);

                if (!empty($terms) && !is_wp_error($terms)) {
                    foreach ($terms as $term) {
                        $rows_to_insert[] = [
                            'post_id'             => $post_id,
                            'facet_name'          => $facet_slug,
                            'facet_value'         => (string) $term->slug,
                            'facet_display_value' => (string) $term->name,
                        ];
                    }
                }
            } elseif (str_starts_with($source, 'meta:')) {
                $meta_key = substr($source, 5);
                $meta_values = get_post_meta($post_id, $meta_key, false);

                if (!empty($meta_values)) {
                    foreach ($meta_values as $val) {
                        if (is_array($val)) {
                            foreach ($val as $sub_val) {
                                if (is_scalar($sub_val) && (string) $sub_val !== '') {
                                    $rows_to_insert[] = [
                                        'post_id'             => $post_id,
                                        'facet_name'          => $facet_slug,
                                        'facet_value'         => (string) $sub_val,
                                        'facet_display_value' => (string) $sub_val,
                                    ];
                                }
                            }
                        } elseif (is_scalar($val) && (string) $val !== '') {
                            $rows_to_insert[] = [
                                'post_id'             => $post_id,
                                'facet_name'          => $facet_slug,
                                'facet_value'         => (string) $val,
                                'facet_display_value' => (string) $val,
                            ];
                        }
                    }
                }
            }
        }

        if (!empty($rows_to_insert)) {
            $this->db->batch_insert($rows_to_insert);
        }
    }

    public function ajax_reindex_batch(): void {
        check_ajax_referer('cff_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Unauthorized permission.', 'custom-facet-filter')], 403);
        }

        $step   = sanitize_text_field($_POST['step'] ?? 'process');
        $offset = isset($_POST['offset']) ? absint($_POST['offset']) : 0;
        $limit  = isset($_POST['limit']) ? absint($_POST['limit']) : 50;

        if ($step === 'init') {
            wp_send_json_success($this->reindex_init());
        }

        wp_send_json_success($this->reindex_batch($offset, $limit));
    }

    /**
     * Public post types that participate in the facet index.
     *
     * @return string[]
     */
    public function get_indexable_post_types(): array {
        $post_types = get_post_types(['public' => true]);
        unset($post_types['attachment']);
        return array_values($post_types);
    }

    public function count_indexable_posts(): int {
        $post_types = $this->get_indexable_post_types();
        if (!$post_types) {
            return 0;
        }

        global $wpdb;
        $placeholders = implode(', ', array_fill(0, count($post_types), '%s'));
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = %s AND post_type IN ({$placeholders})",
            'publish',
            ...$post_types
        ));
    }

    /**
     * Clear the index and report how many published posts will be processed.
     */
    public function reindex_init(): array {
        $this->db->truncate_index();
        $this->settings->bump_cache();

        return [
            'status'      => 'initialized',
            'total_posts' => $this->count_indexable_posts(),
            'offset'      => 0,
        ];
    }

    /**
     * Index the next batch of published posts.
     */
    public function reindex_batch(int $offset = 0, int $limit = 50): array {
        $offset = max(0, $offset);
        $limit  = min(200, max(1, $limit));
        $post_types = $this->get_indexable_post_types();

        $posts = $post_types ? get_posts([
            'post_type'      => $post_types,
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'offset'         => $offset,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ]) : [];

        $processed_count = 0;
        foreach ($posts as $post_id) {
            $this->index_post((int) $post_id);
            $processed_count++;
        }

        $next_offset = $offset + $processed_count;
        $is_finished = count($posts) < $limit;

        if ($is_finished) {
            $this->settings->bump_cache();
        }

        return [
            'status'      => $is_finished ? 'completed' : 'processing',
            'processed'   => $processed_count,
            'next_offset' => $next_offset,
            'is_finished' => $is_finished,
            'stats'       => $this->db->get_stats(),
        ];
    }

    /**
     * Reindex posts for REST and MCP clients.
     *
     * When complete is true, batches continue until the catalog is finished
     * or the time budget is exhausted. The client can resume from next_offset.
     *
     * @param array<string, mixed> $args Reindex options.
     * @return array<string, mixed>
     */
    public function reindex(array $args = []): array {
        $reset    = array_key_exists('reset', $args) ? (bool) $args['reset'] : true;
        $complete = array_key_exists('complete', $args) ? (bool) $args['complete'] : true;
        $offset   = isset($args['offset']) ? absint($args['offset']) : 0;
        $limit    = isset($args['limit']) ? absint($args['limit']) : 50;
        $budget   = isset($args['time_budget']) ? max(1, absint($args['time_budget'])) : 20;

        $init = null;
        if ($reset && $offset === 0) {
            $init = $this->reindex_init();
        }

        $started = microtime(true);
        $processed_total = 0;
        $batch = $this->reindex_batch($offset, $limit);
        $processed_total += (int) $batch['processed'];

        while ($complete && empty($batch['is_finished']) && (microtime(true) - $started) < $budget) {
            $batch = $this->reindex_batch((int) $batch['next_offset'], $limit);
            $processed_total += (int) $batch['processed'];
        }

        return [
            'status'       => !empty($batch['is_finished']) ? 'completed' : 'processing',
            'initialized'  => $init,
            'processed'    => $processed_total,
            'next_offset'  => (int) $batch['next_offset'],
            'is_finished'  => !empty($batch['is_finished']),
            'total_posts'  => $init['total_posts'] ?? $this->count_indexable_posts(),
            'stats'        => $this->db->get_stats(),
        ];
    }
}
