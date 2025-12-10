<?php
/**
 * Admin - Painel administrativo do plugin
 */

if (!defined('ABSPATH')) {
    exit;
}

class CCC_Admin {
    
    private $cache;
    private $generator;
    
    public function __construct($cache, $generator) {
        $this->cache = $cache;
        $this->generator = $generator;
        
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        
        // Admin bar
        add_action('admin_bar_menu', [$this, 'add_admin_bar_menu'], 100);
        
        // Bulk actions
        add_filter('bulk_actions-edit-post', [$this, 'add_bulk_actions']);
        add_filter('bulk_actions-edit-page', [$this, 'add_bulk_actions']);
        add_filter('handle_bulk_actions-edit-post', [$this, 'handle_bulk_actions'], 10, 3);
        add_filter('handle_bulk_actions-edit-page', [$this, 'handle_bulk_actions'], 10, 3);
        
        // Post row actions
        add_filter('post_row_actions', [$this, 'add_row_actions'], 10, 2);
        add_filter('page_row_actions', [$this, 'add_row_actions'], 10, 2);
    }
    
    /**
     * Adiciona menu no admin
     */
    public function add_menu() {
        add_options_page(
            'Critical CSS Cache',
            'Critical CSS',
            'manage_options',
            'critical-css-cache',
            [$this, 'render_settings_page']
        );
    }
    
    /**
     * Registra configurações
     */
    public function register_settings() {
        register_setting('ccc_settings_group', 'ccc_settings', [
            'sanitize_callback' => [$this, 'sanitize_settings']
        ]);
        
        // Seção Principal
        add_settings_section(
            'ccc_main_section',
            'Configurações Gerais',
            null,
            'critical-css-cache'
        );
        
        add_settings_field(
            'enabled',
            'Ativar Plugin',
            [$this, 'render_checkbox_field'],
            'critical-css-cache',
            'ccc_main_section',
            ['field' => 'enabled', 'label' => 'Ativar injeção de CSS crítico']
        );
        
        add_settings_field(
            'viewport_width',
            'Largura do Viewport',
            [$this, 'render_number_field'],
            'critical-css-cache',
            'ccc_main_section',
            ['field' => 'viewport_width', 'default' => 1300, 'description' => 'Largura em pixels para considerar above-the-fold']
        );
        
        add_settings_field(
            'viewport_height',
            'Altura do Viewport',
            [$this, 'render_number_field'],
            'critical-css-cache',
            'ccc_main_section',
            ['field' => 'viewport_height', 'default' => 900, 'description' => 'Altura em pixels para considerar above-the-fold']
        );
        
        // Seção Mobile
        add_settings_section(
            'ccc_mobile_section',
            'Configurações Mobile',
            function() {
                echo '<p>Configure viewports separados para dispositivos móveis. O plugin detecta automaticamente o dispositivo e serve o CSS crítico apropriado.</p>';
            },
            'critical-css-cache'
        );
        
        add_settings_field(
            'mobile_enabled',
            'Ativar Mobile',
            [$this, 'render_checkbox_field'],
            'critical-css-cache',
            'ccc_mobile_section',
            ['field' => 'mobile_enabled', 'label' => 'Gerar CSS crítico separado para mobile']
        );
        
        add_settings_field(
            'mobile_viewport_width',
            'Largura do Viewport Mobile',
            [$this, 'render_number_field'],
            'critical-css-cache',
            'ccc_mobile_section',
            ['field' => 'mobile_viewport_width', 'default' => 375, 'description' => 'Largura típica de smartphones (iPhone: 375px, Android: 360px)']
        );
        
        add_settings_field(
            'mobile_viewport_height',
            'Altura do Viewport Mobile',
            [$this, 'render_number_field'],
            'critical-css-cache',
            'ccc_mobile_section',
            ['field' => 'mobile_viewport_height', 'default' => 812, 'description' => 'Altura típica de smartphones (iPhone X+: 812px)']
        );
        
        add_settings_field(
            'mobile_breakpoint',
            'Breakpoint Mobile',
            [$this, 'render_number_field'],
            'critical-css-cache',
            'ccc_mobile_section',
            ['field' => 'mobile_breakpoint', 'default' => 768, 'description' => 'Largura máxima em pixels para considerar como mobile (usado para filtrar media queries)']
        );
        
        add_settings_field(
            'cache_ttl',
            'TTL do Cache',
            [$this, 'render_select_field'],
            'critical-css-cache',
            'ccc_main_section',
            [
                'field' => 'cache_ttl',
                'options' => [
                    86400 => '1 dia',
                    259200 => '3 dias',
                    604800 => '7 dias',
                    1209600 => '14 dias',
                    2592000 => '30 dias',
                ],
                'description' => 'Tempo de vida do cache'
            ]
        );
        
        add_settings_field(
            'post_types',
            'Post Types',
            [$this, 'render_post_types_field'],
            'critical-css-cache',
            'ccc_main_section',
            ['field' => 'post_types']
        );
        
        // Seção de Otimização
        add_settings_section(
            'ccc_optimization_section',
            'Otimização',
            null,
            'critical-css-cache'
        );
        
        add_settings_field(
            'async_css',
            'CSS Assíncrono',
            [$this, 'render_checkbox_field'],
            'critical-css-cache',
            'ccc_optimization_section',
            ['field' => 'async_css', 'label' => 'Carregar CSS restante de forma assíncrona']
        );
        
        add_settings_field(
            'preload_css',
            'Preload de Fontes',
            [$this, 'render_checkbox_field'],
            'critical-css-cache',
            'ccc_optimization_section',
            ['field' => 'preload_css', 'label' => 'Adicionar preload para fontes críticas']
        );
        
        add_settings_field(
            'minify',
            'Minificar CSS',
            [$this, 'render_checkbox_field'],
            'critical-css-cache',
            'ccc_optimization_section',
            ['field' => 'minify', 'label' => 'Minificar CSS crítico gerado']
        );
        
        // Seção de Exclusões
        add_settings_section(
            'ccc_exclusions_section',
            'Exclusões',
            null,
            'critical-css-cache'
        );
        
        add_settings_field(
            'exclude_urls',
            'Excluir URLs',
            [$this, 'render_textarea_field'],
            'critical-css-cache',
            'ccc_exclusions_section',
            ['field' => 'exclude_urls', 'description' => 'Uma URL por linha. Use * como wildcard.']
        );
        
        add_settings_field(
            'exclude_selectors',
            'Excluir Seletores',
            [$this, 'render_textarea_field'],
            'critical-css-cache',
            'ccc_exclusions_section',
            ['field' => 'exclude_selectors', 'description' => 'Seletores CSS para excluir. Um por linha.']
        );
        
        add_settings_field(
            'include_selectors',
            'Incluir Seletores',
            [$this, 'render_textarea_field'],
            'critical-css-cache',
            'ccc_exclusions_section',
            ['field' => 'include_selectors', 'description' => 'Seletores CSS para sempre incluir. Um por linha.']
        );
        
        // Seção API Externa
        add_settings_section(
            'ccc_api_section',
            'API Externa (Opcional)',
            function() {
                echo '<p>Configure uma API externa para geração de CSS crítico mais precisa (como Critical CSS API, Penthouse, etc.).</p>';
            },
            'critical-css-cache'
        );
        
        add_settings_field(
            'generation_method',
            'Método de Geração',
            [$this, 'render_select_field'],
            'critical-css-cache',
            'ccc_api_section',
            [
                'field' => 'generation_method',
                'options' => [
                    'php' => 'PHP (local)',
                    'external' => 'API Externa',
                ],
            ]
        );
        
        add_settings_field(
            'external_api_url',
            'URL da API',
            [$this, 'render_text_field'],
            'critical-css-cache',
            'ccc_api_section',
            ['field' => 'external_api_url', 'placeholder' => 'https://api.example.com/critical-css']
        );
        
        add_settings_field(
            'external_api_key',
            'Chave da API',
            [$this, 'render_password_field'],
            'critical-css-cache',
            'ccc_api_section',
            ['field' => 'external_api_key']
        );
    }
    
    /**
     * Renderiza campo checkbox
     */
    public function render_checkbox_field($args) {
        $settings = get_option('ccc_settings', []);
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : false;
        $label = isset($args['label']) ? $args['label'] : '';
        
        echo '<label>';
        echo '<input type="checkbox" name="ccc_settings[' . esc_attr($args['field']) . ']" value="1" ' . checked($value, true, false) . '>';
        echo ' ' . esc_html($label);
        echo '</label>';
    }
    
    /**
     * Renderiza campo número
     */
    public function render_number_field($args) {
        $settings = get_option('ccc_settings', []);
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : ($args['default'] ?? '');
        $description = isset($args['description']) ? $args['description'] : '';
        
        echo '<input type="number" name="ccc_settings[' . esc_attr($args['field']) . ']" value="' . esc_attr($value) . '" class="small-text">';
        
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }
    
    /**
     * Renderiza campo texto
     */
    public function render_text_field($args) {
        $settings = get_option('ccc_settings', []);
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : '';
        $placeholder = isset($args['placeholder']) ? $args['placeholder'] : '';
        
        echo '<input type="text" name="ccc_settings[' . esc_attr($args['field']) . ']" value="' . esc_attr($value) . '" class="regular-text" placeholder="' . esc_attr($placeholder) . '">';
    }
    
    /**
     * Renderiza campo senha
     */
    public function render_password_field($args) {
        $settings = get_option('ccc_settings', []);
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : '';
        
        echo '<input type="password" name="ccc_settings[' . esc_attr($args['field']) . ']" value="' . esc_attr($value) . '" class="regular-text">';
    }
    
    /**
     * Renderiza campo select
     */
    public function render_select_field($args) {
        $settings = get_option('ccc_settings', []);
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : '';
        $options = isset($args['options']) ? $args['options'] : [];
        $description = isset($args['description']) ? $args['description'] : '';
        
        echo '<select name="ccc_settings[' . esc_attr($args['field']) . ']">';
        foreach ($options as $key => $label) {
            echo '<option value="' . esc_attr($key) . '" ' . selected($value, $key, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
        
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }
    
    /**
     * Renderiza campo textarea
     */
    public function render_textarea_field($args) {
        $settings = get_option('ccc_settings', []);
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : [];
        $description = isset($args['description']) ? $args['description'] : '';
        
        if (is_array($value)) {
            $value = implode("\n", $value);
        }
        
        echo '<textarea name="ccc_settings[' . esc_attr($args['field']) . ']" rows="5" cols="50" class="large-text code">' . esc_textarea($value) . '</textarea>';
        
        if ($description) {
            echo '<p class="description">' . esc_html($description) . '</p>';
        }
    }
    
    /**
     * Renderiza campo de post types
     */
    public function render_post_types_field($args) {
        $settings = get_option('ccc_settings', []);
        $value = isset($settings[$args['field']]) ? $settings[$args['field']] : ['post', 'page'];
        
        $post_types = get_post_types(['public' => true], 'objects');
        
        foreach ($post_types as $pt) {
            $checked = in_array($pt->name, $value) ? 'checked' : '';
            echo '<label style="display: block; margin-bottom: 5px;">';
            echo '<input type="checkbox" name="ccc_settings[' . esc_attr($args['field']) . '][]" value="' . esc_attr($pt->name) . '" ' . $checked . '>';
            echo ' ' . esc_html($pt->label);
            echo '</label>';
        }
    }
    
    /**
     * Sanitiza configurações
     */
    public function sanitize_settings($input) {
        $sanitized = [];
        
        $sanitized['enabled'] = !empty($input['enabled']);
        
        // Desktop viewport
        $sanitized['viewport_width'] = absint($input['viewport_width'] ?? 1300);
        $sanitized['viewport_height'] = absint($input['viewport_height'] ?? 900);
        
        // Mobile viewport
        $sanitized['mobile_enabled'] = !empty($input['mobile_enabled']);
        $sanitized['mobile_viewport_width'] = absint($input['mobile_viewport_width'] ?? 375);
        $sanitized['mobile_viewport_height'] = absint($input['mobile_viewport_height'] ?? 812);
        $sanitized['mobile_breakpoint'] = absint($input['mobile_breakpoint'] ?? 768);
        
        // Cache
        $sanitized['cache_ttl'] = absint($input['cache_ttl'] ?? 604800);
        
        // Otimização
        $sanitized['async_css'] = !empty($input['async_css']);
        $sanitized['preload_css'] = !empty($input['preload_css']);
        $sanitized['minify'] = !empty($input['minify']);
        
        // API
        $sanitized['generation_method'] = sanitize_text_field($input['generation_method'] ?? 'php');
        $sanitized['external_api_url'] = esc_url_raw($input['external_api_url'] ?? '');
        $sanitized['external_api_key'] = sanitize_text_field($input['external_api_key'] ?? '');
        
        // Post types
        $sanitized['post_types'] = [];
        if (!empty($input['post_types']) && is_array($input['post_types'])) {
            $sanitized['post_types'] = array_map('sanitize_text_field', $input['post_types']);
        }
        
        // Arrays de texto
        foreach (['exclude_urls', 'exclude_selectors', 'include_selectors'] as $field) {
            $sanitized[$field] = [];
            if (!empty($input[$field])) {
                $lines = is_array($input[$field]) ? $input[$field] : explode("\n", $input[$field]);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (!empty($line)) {
                        $sanitized[$field][] = sanitize_text_field($line);
                    }
                }
            }
        }
        
        return $sanitized;
    }
    
    /**
     * Enfileira assets do admin
     */
    public function enqueue_assets($hook) {
        if ($hook !== 'settings_page_critical-css-cache') {
            return;
        }
        
        wp_enqueue_style(
            'ccc-admin',
            CCC_PLUGIN_URL . 'assets/css/admin.css',
            [],
            CCC_VERSION
        );
        
        wp_enqueue_script(
            'ccc-admin',
            CCC_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery'],
            CCC_VERSION,
            true
        );
        
        wp_localize_script('ccc-admin', 'cccAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('ccc_admin_nonce'),
            'strings' => [
                'generating' => 'Gerando...',
                'clearing' => 'Limpando...',
                'success' => 'Sucesso!',
                'error' => 'Erro!',
                'confirmClear' => 'Tem certeza que deseja limpar todo o cache?',
            ],
        ]);
    }
    
    /**
     * Renderiza página de configurações
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $stats = $this->cache->get_stats();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <!-- Stats Box -->
            <div class="ccc-stats-box">
                <h2>Estatísticas do Cache</h2>
                <div class="ccc-stats-grid">
                    <div class="ccc-stat">
                        <span class="ccc-stat-value"><?php echo esc_html($stats['total_files']); ?></span>
                        <span class="ccc-stat-label">Páginas em Cache</span>
                    </div>
                    <div class="ccc-stat">
                        <span class="ccc-stat-value"><?php echo esc_html($stats['total_size_formatted']); ?></span>
                        <span class="ccc-stat-label">Tamanho Total</span>
                    </div>
                    <div class="ccc-stat">
                        <span class="ccc-stat-value ccc-cache-dir"><?php echo esc_html($stats['cache_dir']); ?></span>
                        <span class="ccc-stat-label">Diretório do Cache</span>
                    </div>
                </div>
                
                <div class="ccc-actions">
                    <button type="button" class="button button-secondary" id="ccc-clear-all">
                        Limpar Todo Cache
                    </button>
                    <button type="button" class="button button-secondary" id="ccc-generate-all">
                        Gerar para Todas Páginas
                    </button>
                    <button type="button" class="button button-secondary" id="ccc-refresh-stats">
                        Atualizar Estatísticas
                    </button>
                </div>
            </div>
            
            <!-- Generate Single URL -->
            <div class="ccc-generate-box">
                <h2>Gerar CSS Crítico</h2>
                <div class="ccc-generate-form">
                    <input type="url" id="ccc-generate-url" placeholder="https://seu-site.com/pagina" class="regular-text">
                    <select id="ccc-generate-device">
                        <option value="both">Ambos (Desktop + Mobile)</option>
                        <option value="desktop">Apenas Desktop</option>
                        <option value="mobile">Apenas Mobile</option>
                    </select>
                    <button type="button" class="button button-primary" id="ccc-generate-single">
                        Gerar
                    </button>
                </div>
                <p class="description">
                    Dica: Use <code>?ccc_device=mobile</code> ou <code>?ccc_device=desktop</code> na URL para testar o CSS de cada dispositivo.
                </p>
                <div id="ccc-generate-result"></div>
            </div>
            
            <!-- Cache Items -->
            <?php if (!empty($stats['items'])): ?>
            <div class="ccc-cache-items">
                <h2>Itens em Cache</h2>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th>URL</th>
                            <th>Dispositivo</th>
                            <th>Tamanho</th>
                            <th>Idade</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['items'] as $item): ?>
                        <tr>
                            <td>
                                <a href="<?php echo esc_url($item['url']); ?>" target="_blank">
                                    <?php echo esc_html($item['url']); ?>
                                </a>
                            </td>
                            <td>
                                <?php 
                                $device = isset($item['device']) ? $item['device'] : 'desktop';
                                $device_icon = ($device === 'mobile') ? '📱' : '🖥️';
                                echo $device_icon . ' ' . ucfirst($device);
                                ?>
                            </td>
                            <td><?php echo esc_html($item['size_formatted']); ?></td>
                            <td><?php echo esc_html($item['age']); ?></td>
                            <td>
                                <?php if ($item['expired']): ?>
                                    <span class="ccc-status ccc-status-expired">Expirado</span>
                                <?php else: ?>
                                    <span class="ccc-status ccc-status-valid">Válido</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button type="button" class="button button-small ccc-regenerate" data-url="<?php echo esc_url($item['url']); ?>" data-device="<?php echo esc_attr($device); ?>">
                                    Regenerar
                                </button>
                                <button type="button" class="button button-small ccc-delete" data-url="<?php echo esc_url($item['url']); ?>" data-device="<?php echo esc_attr($device); ?>">
                                    Excluir
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
            
            <!-- Settings Form -->
            <form method="post" action="options.php">
                <?php
                settings_fields('ccc_settings_group');
                do_settings_sections('critical-css-cache');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }
    
    /**
     * Adiciona menu na admin bar
     */
    public function add_admin_bar_menu($wp_admin_bar) {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        $wp_admin_bar->add_node([
            'id' => 'critical-css-cache',
            'title' => 'Critical CSS',
            'href' => admin_url('options-general.php?page=critical-css-cache'),
        ]);
        
        $wp_admin_bar->add_node([
            'id' => 'critical-css-clear',
            'parent' => 'critical-css-cache',
            'title' => 'Limpar Cache',
            'href' => '#',
            'meta' => ['class' => 'ccc-clear-cache-link'],
        ]);
        
        if (!is_admin() && !is_customize_preview()) {
            global $wp;
            $current_url = home_url($wp->request);
            
            $wp_admin_bar->add_node([
                'id' => 'critical-css-generate-current',
                'parent' => 'critical-css-cache',
                'title' => 'Gerar para Esta Página',
                'href' => '#',
                'meta' => [
                    'class' => 'ccc-generate-current-link',
                    'data-url' => $current_url,
                ],
            ]);
        }
    }
    
    /**
     * Adiciona bulk actions
     */
    public function add_bulk_actions($actions) {
        $actions['ccc_generate'] = 'Gerar CSS Crítico';
        $actions['ccc_clear'] = 'Limpar Cache CSS';
        return $actions;
    }
    
    /**
     * Processa bulk actions
     */
    public function handle_bulk_actions($redirect_to, $action, $post_ids) {
        if ($action !== 'ccc_generate' && $action !== 'ccc_clear') {
            return $redirect_to;
        }
        
        foreach ($post_ids as $post_id) {
            $url = get_permalink($post_id);
            
            if ($action === 'ccc_generate') {
                $this->generator->generate($url, true);
            } else {
                $this->cache->delete($url);
            }
        }
        
        $redirect_to = add_query_arg('ccc_processed', count($post_ids), $redirect_to);
        return $redirect_to;
    }
    
    /**
     * Adiciona ações na linha do post
     */
    public function add_row_actions($actions, $post) {
        if (!current_user_can('manage_options')) {
            return $actions;
        }
        
        $url = get_permalink($post->ID);
        
        $actions['ccc_generate'] = sprintf(
            '<a href="#" class="ccc-row-generate" data-url="%s" data-post-id="%d">Gerar CSS Crítico</a>',
            esc_url($url),
            $post->ID
        );
        
        return $actions;
    }
}
