<?php
defined('ABSPATH') || exit;

$message = sanitize_text_field($_GET['message'] ?? '');
$db_stats = cff()->db->get_stats();
?>
<div class="wrap cff-wrap">
    <h1 class="wp-heading-inline"><?php _e('Фильтр записей', 'custom-facet-filter'); ?></h1>
    <nav class="nav-tab-wrapper cff-tabs" aria-label="<?php esc_attr_e('Разделы плагина', 'custom-facet-filter'); ?>">
        <a href="<?php echo esc_url(admin_url('admin.php?page=custom-facets&tab=facets')); ?>" class="nav-tab nav-tab-active"><?php esc_html_e('Фасеты', 'custom-facet-filter'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=custom-facets&tab=docs')); ?>" class="nav-tab"><?php esc_html_e('Интеграция', 'custom-facet-filter'); ?></a>
    </nav>
    <a href="<?php echo esc_url(admin_url('admin.php?page=custom-facets&action=new')); ?>" class="button button-secondary cff-header-action">
        <?php _e('Добавить новый', 'custom-facet-filter'); ?>
    </a>

    <!-- System Action: Reindex Button -->
    <button type="button" id="cff-open-reindex-modal" class="button button-secondary cff-header-action cff-reindex-trigger">
        <span class="dashicons dashicons-update" aria-hidden="true"></span>
        <?php _e('Переиндексировать базу', 'custom-facet-filter'); ?>
    </button>

    <hr class="wp-header-end">

    <?php if ($message === 'saved') : ?>
        <div class="notice notice-success is-dismissible">
            <p><?php _e('Настройки фасета успешно сохранены.', 'custom-facet-filter'); ?></p>
        </div>
    <?php elseif ($message === 'deleted') : ?>
        <div class="notice notice-info is-dismissible">
            <p><?php _e('Фасет удален, индекс очищен.', 'custom-facet-filter'); ?></p>
        </div>
    <?php endif; ?>

    <!-- System Stats & API Quick Info -->
    <div class="cff-status-card">
        <div class="cff-status-item">
            <strong><?php _e('REST Endpoint:', 'custom-facet-filter'); ?></strong>
            <code>POST /wp-json/custom-facets/v1/filter</code>
        </div>
        <div class="cff-status-item">
            <strong><?php _e('Настройка и MCP:', 'custom-facet-filter'); ?></strong>
            <code>GET /wp-json/custom-facets/v1/markup</code>
        </div>
        <div class="cff-status-item">
            <strong><?php _e('Таблица индекса:', 'custom-facet-filter'); ?></strong>
            <code><?php echo esc_html(cff()->db->get_table_name()); ?></code>
        </div>
        <div class="cff-status-item">
            <strong><?php _e('Проиндексировано записей:', 'custom-facet-filter'); ?></strong>
            <span class="cff-count-pill"><?php echo number_format_i18n($db_stats['total_posts']); ?> постов (<?php echo number_format_i18n($db_stats['total_rows']); ?> строк)</span>
        </div>
    </div>

    <!-- Re-indexing Progress Modal (hidden by default) -->
    <div id="cff-reindex-modal" class="cff-modal" style="display:none;">
        <div class="cff-modal-overlay"></div>
        <div class="cff-modal-content">
            <h2><?php _e('Синхронизация и переиндексация базы', 'custom-facet-filter'); ?></h2>
            <p><?php _e('Таблица <code>wp_custom_facet_index</code> будет очищена и заполнена актуальными значениями метаполей и таксономий.', 'custom-facet-filter'); ?></p>

            <div class="cff-progress-wrap">
                <div class="cff-progress-bar" id="cff-progress-bar" style="width: 0%;"></div>
            </div>
            <div id="cff-progress-text" class="cff-progress-status"><?php _e('Готов к запуску...', 'custom-facet-filter'); ?></div>

            <div class="cff-modal-footer">
                <button type="button" id="cff-start-reindex-btn" class="button button-primary"><?php _e('Начать индексацию', 'custom-facet-filter'); ?></button>
                <button type="button" id="cff-close-modal-btn" class="button button-secondary"><?php _e('Закрыть', 'custom-facet-filter'); ?></button>
            </div>
        </div>
    </div>

    <!-- WP List Table -->
    <form method="post">
        <?php $list_table->display(); ?>
    </form>
</div>
