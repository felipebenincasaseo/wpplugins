/**
 * Critical CSS Cache - Admin Scripts
 */

(function($) {
    'use strict';

    var CCC_Admin = {
        
        init: function() {
            this.bindEvents();
        },
        
        bindEvents: function() {
            // Clear all cache
            $('#ccc-clear-all').on('click', this.clearAllCache.bind(this));
            
            // Generate all
            $('#ccc-generate-all').on('click', this.generateAll.bind(this));
            
            // Refresh stats
            $('#ccc-refresh-stats').on('click', this.refreshStats.bind(this));
            
            // Generate single
            $('#ccc-generate-single').on('click', this.generateSingle.bind(this));
            
            // Enter key on URL input
            $('#ccc-generate-url').on('keypress', function(e) {
                if (e.which === 13) {
                    e.preventDefault();
                    $('#ccc-generate-single').click();
                }
            });
            
            // Regenerate item
            $(document).on('click', '.ccc-regenerate', this.regenerateItem.bind(this));
            
            // Delete item
            $(document).on('click', '.ccc-delete', this.deleteItem.bind(this));
            
            // Row actions
            $(document).on('click', '.ccc-row-generate', this.rowGenerate.bind(this));
            
            // Admin bar actions
            $(document).on('click', '.ccc-clear-cache-link a', this.adminBarClear.bind(this));
            $(document).on('click', '.ccc-generate-current-link a', this.adminBarGenerate.bind(this));
        },
        
        clearAllCache: function(e) {
            e.preventDefault();
            
            if (!confirm(cccAdmin.strings.confirmClear)) {
                return;
            }
            
            var $btn = $(e.currentTarget);
            $btn.addClass('ccc-loading');
            
            $.ajax({
                url: cccAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ccc_clear_cache',
                    nonce: cccAdmin.nonce,
                    type: 'all'
                },
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert(response.data.message || cccAdmin.strings.error);
                    }
                },
                error: function() {
                    alert(cccAdmin.strings.error);
                },
                complete: function() {
                    $btn.removeClass('ccc-loading');
                }
            });
        },
        
        generateAll: function(e) {
            e.preventDefault();
            
            var $btn = $(e.currentTarget);
            $btn.addClass('ccc-loading').text(cccAdmin.strings.generating);
            
            // This would typically trigger a background process
            // For now, we'll show a message
            alert('Esta funcionalidade irá gerar CSS crítico para todas as páginas publicadas. Para sites grandes, isso pode demorar alguns minutos.');
            
            $btn.removeClass('ccc-loading').text('Gerar para Todas Páginas');
        },
        
        refreshStats: function(e) {
            e.preventDefault();
            location.reload();
        },
        
        generateSingle: function(e) {
            e.preventDefault();
            
            var url = $('#ccc-generate-url').val().trim();
            var device = $('#ccc-generate-device').val();
            var $result = $('#ccc-generate-result');
            var $btn = $(e.currentTarget);
            
            if (!url) {
                $result.removeClass('success error loading')
                       .addClass('error')
                       .html('Por favor, insira uma URL válida.')
                       .show();
                return;
            }
            
            $btn.addClass('ccc-loading');
            $result.removeClass('success error')
                   .addClass('loading')
                   .html('Gerando CSS crítico para ' + (device === 'both' ? 'Desktop e Mobile' : device) + '...')
                   .show();
            
            $.ajax({
                url: cccAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ccc_generate_critical',
                    nonce: cccAdmin.nonce,
                    url: url,
                    device: device
                },
                success: function(response) {
                    $result.removeClass('loading');
                    
                    if (response.success) {
                        var html = '<strong>Sucesso!</strong><br>';
                        
                        if (response.data.results) {
                            // Resultado para ambos dispositivos
                            if (response.data.results.desktop) {
                                var d = response.data.results.desktop;
                                html += '🖥️ Desktop: ' + (d.success ? d.size + ' bytes' : 'Erro - ' + d.message) + '<br>';
                            }
                            if (response.data.results.mobile) {
                                var m = response.data.results.mobile;
                                html += '📱 Mobile: ' + (m.success ? m.size + ' bytes' : 'Erro - ' + m.message) + '<br>';
                            }
                            html += '<strong>Total: ' + response.data.total_size + ' bytes</strong>';
                        } else {
                            // Resultado para dispositivo único
                            html += (response.data.device === 'mobile' ? '📱' : '🖥️') + ' ';
                            html += 'Tamanho: ' + response.data.size + ' bytes<br>';
                            if (response.data.css_preview) {
                                html += '<details><summary>Preview do CSS</summary><pre style="white-space: pre-wrap; font-size: 11px;">' + 
                                        response.data.css_preview + '</pre></details>';
                            }
                        }
                        
                        $result.addClass('success').html(html);
                        
                        // Reload page after 2 seconds to show new item
                        setTimeout(function() {
                            location.reload();
                        }, 2000);
                    } else {
                        $result.addClass('error')
                               .html('<strong>Erro:</strong> ' + response.data.message);
                    }
                },
                error: function() {
                    $result.removeClass('loading')
                           .addClass('error')
                           .html('<strong>Erro:</strong> Falha na comunicação com o servidor.');
                },
                complete: function() {
                    $btn.removeClass('ccc-loading');
                }
            });
        },
        
        regenerateItem: function(e) {
            e.preventDefault();
            
            var $btn = $(e.currentTarget);
            var url = $btn.data('url');
            var device = $btn.data('device') || 'desktop';
            
            $btn.addClass('ccc-loading');
            
            $.ajax({
                url: cccAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ccc_generate_critical',
                    nonce: cccAdmin.nonce,
                    url: url,
                    device: device
                },
                success: function(response) {
                    if (response.success) {
                        location.reload();
                    } else {
                        alert(response.data.message || cccAdmin.strings.error);
                    }
                },
                error: function() {
                    alert(cccAdmin.strings.error);
                },
                complete: function() {
                    $btn.removeClass('ccc-loading');
                }
            });
        },
        
        deleteItem: function(e) {
            e.preventDefault();
            
            if (!confirm('Tem certeza que deseja excluir este cache?')) {
                return;
            }
            
            var $btn = $(e.currentTarget);
            var url = $btn.data('url');
            var device = $btn.data('device') || null;
            var $row = $btn.closest('tr');
            
            $btn.addClass('ccc-loading');
            
            $.ajax({
                url: cccAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ccc_clear_cache',
                    nonce: cccAdmin.nonce,
                    type: 'single',
                    url: url,
                    device: device
                },
                success: function(response) {
                    if (response.success) {
                        $row.fadeOut(300, function() {
                            $(this).remove();
                        });
                    } else {
                        alert(response.data.message || cccAdmin.strings.error);
                    }
                },
                error: function() {
                    alert(cccAdmin.strings.error);
                },
                complete: function() {
                    $btn.removeClass('ccc-loading');
                }
            });
        },
        
        rowGenerate: function(e) {
            e.preventDefault();
            
            var $link = $(e.currentTarget);
            var url = $link.data('url');
            var originalText = $link.text();
            
            $link.text(cccAdmin.strings.generating);
            
            $.ajax({
                url: cccAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ccc_generate_critical',
                    nonce: cccAdmin.nonce,
                    url: url
                },
                success: function(response) {
                    if (response.success) {
                        $link.text(cccAdmin.strings.success);
                        setTimeout(function() {
                            $link.text(originalText);
                        }, 2000);
                    } else {
                        $link.text(cccAdmin.strings.error);
                        setTimeout(function() {
                            $link.text(originalText);
                        }, 2000);
                    }
                },
                error: function() {
                    $link.text(cccAdmin.strings.error);
                    setTimeout(function() {
                        $link.text(originalText);
                    }, 2000);
                }
            });
        },
        
        adminBarClear: function(e) {
            e.preventDefault();
            
            if (!confirm(cccAdmin.strings.confirmClear)) {
                return;
            }
            
            $.ajax({
                url: cccAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ccc_clear_cache',
                    nonce: cccAdmin.nonce,
                    type: 'all'
                },
                success: function(response) {
                    if (response.success) {
                        alert('Cache limpo com sucesso!');
                    }
                }
            });
        },
        
        adminBarGenerate: function(e) {
            e.preventDefault();
            
            var $link = $(e.currentTarget);
            var url = $link.parent().data('url') || window.location.href;
            
            $.ajax({
                url: cccAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'ccc_generate_critical',
                    nonce: cccAdmin.nonce,
                    url: url
                },
                success: function(response) {
                    if (response.success) {
                        alert('CSS crítico gerado com sucesso!');
                    } else {
                        alert('Erro: ' + response.data.message);
                    }
                }
            });
        }
    };
    
    $(document).ready(function() {
        CCC_Admin.init();
    });
    
})(jQuery);
