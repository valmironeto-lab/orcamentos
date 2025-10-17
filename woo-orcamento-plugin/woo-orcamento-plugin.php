<?php
/**
 * Plugin Name:       WooCommerce - Solicitação de Orçamento
 * Plugin URI:        https://seusite.com/
 * Description:       Adiciona um sistema de solicitação de orçamento ao WooCommerce. Os clientes podem montar uma lista e enviá-la por e-mail em vez de comprar diretamente.
 * Version:           1.1.6
 * Author:            Gemini AI
 * Author URI:        https://gemini.google.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       woo-orcamento
 * Domain Path:       /languages
 * WC requires at least: 4.0
 * WC tested up to: 8.5
 * Features: Automattic\WooCommerce\Blocks\AIContent\HPOS_COMPATIBLE
 */

// Impede o acesso direto ao arquivo.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Garante que o WooCommerce está ativo.
if ( ! in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) ) ) {
    return;
}

if ( ! class_exists( 'Woo_Orcamento_Plugin' ) ) {

    /**
     * Classe principal do plugin.
     */
    class Woo_Orcamento_Plugin {

        /**
         * Instância da classe.
         * @var Woo_Orcamento_Plugin
         */
        private static $instance;

        /**
         * Garante que apenas uma instância da classe seja carregada.
         */
        public static function get_instance() {
            if ( null === self::$instance ) {
                self::$instance = new self();
            }
            return self::$instance;
        }

        /**
         * Construtor da classe.
         */
        private function __construct() {
            // Hooks do Backend (Administração)
            add_filter( 'woocommerce_settings_tabs_array', [ $this, 'adicionar_aba_configuracoes' ], 50 );
            add_action( 'woocommerce_settings_tabs_orcamento', [ $this, 'exibir_pagina_configuracoes' ] );
            add_action( 'woocommerce_update_options_orcamento', [ $this, 'salvar_configuracoes' ] );

            // Apenas adiciona os hooks de frontend se o plugin estiver ativo.
            if ( 'yes' === get_option('woo_orcamento_ativo', 'yes') ) {
                add_action( 'init', [ $this, 'processar_adicao_ao_orcamento' ] );
                add_action( 'init', [ $this, 'processar_formulario_orcamento' ] );
                add_shortcode( 'lista_orcamento_woo', [ $this, 'renderizar_shortcode_lista' ] );
                add_action('wp_head', [ $this, 'adicionar_estilos_personalizados' ]);

                $modo_botao = get_option('woo_orcamento_modo_botao', 'substituir');

                // --- COMPATIBILIDADE ---
                // Hook para a página de produto único (padrão WooCommerce).
                add_action( 'woocommerce_single_product_summary', [ $this, 'remover_botao_comprar_single' ], 1 );
                add_action( 'woocommerce_single_product_summary', [ $this, 'adicionar_formulario_no_produto' ], 30 );

                // Hook específico para o plugin Bluegridgallery.
                add_action( 'bmd_after_product_card_content', [ $this, 'adicionar_formulario_para_bluegrid' ], 10, 1 );

                if ( $modo_botao === 'substituir' ) {
                    add_action('wp_head', [ $this, 'adicionar_css_esconder_comprar' ]);
                }
            }
        }
        
        // --- MÉTODOS DE COMPATIBILIDADE ---
        
        public function remover_botao_comprar_single(){
            $modo_botao = get_option('woo_orcamento_modo_botao', 'substituir');
            if ($modo_botao === 'substituir') {
                remove_action('woocommerce_single_product_summary', 'woocommerce_template_single_add_to_cart', 30);
            }
        }
        
        public function adicionar_css_esconder_comprar() {
             ?>
            <style type="text/css">
                /* Oculta o botão 'Comprar' padrão quando o modo 'substituir' está ativo */
                body .bmd-product-card .add_to_cart_button,
                body .single-product button.single_add_to_cart_button {
                    display: none !important;
                    visibility: hidden !important;
                }
            </style>
            <?php
        }

        // --- MÉTODOS DE CONFIGURAÇÃO (BACKEND) ---

        public function adicionar_aba_configuracoes( $tabs ) {
            $tabs['orcamento'] = __( 'Orçamentos', 'woo-orcamento' );
            return $tabs;
        }

        public function exibir_pagina_configuracoes() {
            woocommerce_admin_fields( $this->get_campos_configuracoes() );
        }

        public function salvar_configuracoes() {
            woocommerce_update_options( $this->get_campos_configuracoes() );
        }

        public function get_campos_configuracoes() {
            return apply_filters('wc_orcamento_settings', [
                [
                    'title' => __( 'Configurações do Plugin de Orçamento', 'woo-orcamento' ),
                    'type'  => 'title',
                    'desc'  => __( 'Personalize o funcionamento do sistema de solicitação de orçamentos.', 'woo-orcamento' ),
                    'id'    => 'woo_orcamento_options'
                ],
                [
                    'title'   => __( 'Ativar Plugin', 'woo-orcamento' ),
                    'desc'    => __( 'Ativa ou desativa globalmente a funcionalidade de orçamento.', 'woo-orcamento' ),
                    'id'      => 'woo_orcamento_ativo',
                    'type'    => 'checkbox',
                    'default' => 'yes'
                ],
                [
                    'title'   => __( 'E-mail do Destinatário', 'woo-orcamento' ),
                    'desc'    => __( 'O e-mail que receberá as solicitações de orçamento. Padrão: e-mail do admin.', 'woo-orcamento' ),
                    'id'      => 'woo_orcamento_email_destinatario',
                    'type'    => 'email',
                    'default' => get_option( 'admin_email' )
                ],
                [
                    'title'   => __( 'Página da Lista de Orçamento', 'woo-orcamento' ),
                    'desc'    => __( 'Selecione a página onde o shortcode será inserido.', 'woo-orcamento' ),
                    'id'      => 'woo_orcamento_pagina_id',
                    'type'    => 'single_select_page',
                    'class'   => 'wc-enhanced-select'
                ],
                 [
                    'type'  => 'title', // Usado para exibir texto informativo
                    'desc'  => __( 'Para exibir a lista e o formulário, use o shortcode a seguir na página que você selecionou: <strong>[lista_orcamento_woo]</strong>', 'woo-orcamento' ),
                    'id'    => 'woo_orcamento_shortcode_info'
                ],
                [
                    'title'   => __( 'Modo de exibição do botão', 'woo-orcamento' ),
                    'id'      => 'woo_orcamento_modo_botao',
                    'type'    => 'radio',
                    'options' => [
                        'substituir' => __( 'Substituir o botão "Comprar"', 'woo-orcamento' ),
                        'adicionar'  => __( 'Adicionar ao lado do botão "Comprar"', 'woo-orcamento' )
                    ],
                    'default' => 'substituir'
                ],
                 [
                    'title'   => __( 'Texto do Botão', 'woo-orcamento' ),
                    'id'      => 'woo_orcamento_texto_botao',
                    'type'    => 'text',
                    'default' => __( 'Adicionar ao Orçamento', 'woo-orcamento' ),
                    'desc'    => __( 'Texto exibido no botão para adicionar um item à lista.', 'woo-orcamento' ),
                ],
                ['type' => 'sectionend', 'id' => 'woo_orcamento_options'],
            ]);
        }

        // --- MÉTODOS DE EXIBIÇÃO DO BOTÃO (FRONTEND) ---

        public function adicionar_formulario_para_bluegrid( $product ) {
            if (is_a($product, 'WC_Product')) {
                 echo $this->get_formulario_add_orcamento_html($product, 'gallery');
            }
        }

        public function adicionar_formulario_no_produto() {
            if ( is_admin() ) return;
            global $product;
            echo $this->get_formulario_add_orcamento_html($product, 'single');
        }
        
        private function get_formulario_add_orcamento_html($product, $context = 'single') {
            if ( ! is_a($product, 'WC_Product') ) {
                return '';
            }
            
            ob_start();

            $product_id = $product->get_id();
            $texto_botao = get_option('woo_orcamento_texto_botao', __('Adicionar ao Orçamento', 'woo-orcamento'));

            ?>
            <div class="woo-orcamento-form-wrapper">
                <form class="woo-orcamento-form" method="get" action="<?php echo esc_url( get_permalink( $product_id ) ); ?>">
                    <?php 
                    // Renderiza o campo de quantidade apenas na galeria. Na pág de produto, ele já existe.
                    if ($context === 'gallery'){
                        woocommerce_quantity_input( [ 'min_value' => 1 ], $product, false );
                    }
                    ?>
                    <input type="hidden" name="add-to-quote" value="<?php echo esc_attr($product_id); ?>">
                    <button type="submit" class="button add_to_quote_button"><?php echo esc_html($texto_botao); ?></button>
                </form>
                <?php echo $this->get_html_link_ver_lista(); ?>
            </div>
            <?php
            
            return ob_get_clean();
        }
        
        private function get_html_link_ver_lista() {
            if ( is_admin() ) return '';
            $pagina_id = get_option('woo_orcamento_pagina_id');
            if ( !$pagina_id ) return '';
            if ( ! function_exists('WC') || ! WC()->session ) return '';
            $lista = WC()->session->get('lista_orcamento', []);
            if (empty($lista)) return '';
            return sprintf(
                '<a href="%s" class="button view_quote_button">%s</a>',
                esc_url(get_permalink($pagina_id)),
                __('Ver Lista de Orçamento', 'woo-orcamento')
            );
        }

        // --- MÉTODOS DE ESTILIZAÇÃO (FRONTEND) ---
        
        public function adicionar_estilos_personalizados() {
            ?>
            <style type="text/css">
                /* Container geral */
                .woo-orcamento-form-wrapper { margin-top: 15px !important; clear: both; width: 100%; padding: 0 15px 15px; box-sizing: border-box; }
                .woo-orcamento-form { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }
                /* Página de Produto Único */
                .single-product .summary .woo-orcamento-form { flex-wrap: wrap; padding: 0; }
                .single-product .summary .woo-orcamento-form .add_to_quote_button,
                .single-product .summary form.cart .quantity { flex-basis: 100%; }
                .woo-orcamento-form .quantity { margin: 0; }
                /* Campo de quantidade */
                .woo-orcamento-form .quantity .qty,
                .single-product form.cart .quantity .qty { width: 100px !important; text-align: center; padding: 0 5px !important; height: 40px !important; border: 1px solid #ddd !important; font-size: 18px !important; color: #212529 !important; }
                .woo-orcamento-form .add_to_quote_button { flex-grow: 1; width: auto !important; margin: 0 !important; height: 40px !important; line-height: 1 !important; }
                /* Botão Principal: Adicionar/Enviar */
                .add_to_quote_button,
                form.woocommerce button[name="submeter_orcamento"] { background-color: #00509a !important; color: #ffffff !important; border-radius: 5px !important; padding: 10px 16px !important; font-weight: bold !important; border: none !important; text-align: center; transition: background-color 0.3s ease !important; width: 100%; display: block; box-sizing: border-box; }
                .add_to_quote_button:hover,
                form.woocommerce button[name="submeter_orcamento"]:hover { background-color: #003d75 !important; color: #ffffff !important; }
                /* Botão Secundário: Ver Lista */
                .view_quote_button { background-color: #f1f1f1 !important; color: #00509a !important; border: 1px solid #00509a !important; border-radius: 5px !important; padding: 8px 14px !important; font-weight: bold !important; text-align: center; transition: background-color 0.3s ease, color 0.3s ease !important; display: block; width: 100%; box-sizing: border-box; }
                .view_quote_button:hover { background-color: #00509a !important; color: #ffffff !important; }
                /* Botão de Atualizar Lista */
                form.woocommerce button[name="atualizar_lista"] { background-color: #6c757d !important; color: #ffffff !important; border-radius: 5px !important; padding: 10px 16px !important; font-weight: bold !important; border: none !important; transition: background-color 0.3s ease !important; }
                form.woocommerce button[name="atualizar_lista"]:hover { background-color: #5a6268 !important; }
                /* Botão de Remover Item (X) */
                .shop_table .remove { background-color: #dc3545 !important; color: white !important; border-radius: 50% !important; width: 28px !important; height: 28px !important; line-height: 28px !important; text-align: center; font-weight: bold; font-size: 18px !important; padding: 0 !important; }
                .shop_table .remove:hover { background-color: #c82333 !important; color: white !important; }
            </style>
            <?php
        }

        // --- LÓGICA DO ORÇAMENTO ---

        public function processar_adicao_ao_orcamento() {
            if ( isset( $_GET['add-to-quote'] ) ) {
                $product_id = intval( $_GET['add-to-quote'] );
                $quantity = isset($_REQUEST['quantity']) ? intval($_REQUEST['quantity']) : 1;
                if ($quantity < 1) $quantity = 1;

                if ( $product_id > 0 ) {
                    $lista = WC()->session->get( 'lista_orcamento', [] );
                    if ( isset( $lista[ $product_id ] ) ) {
                        $lista[ $product_id ]['quantity'] += $quantity;
                    } else {
                        $lista[ $product_id ] = [ 'product_id' => $product_id, 'quantity' => $quantity ];
                    }
                    WC()->session->set( 'lista_orcamento', $lista );
                    wc_add_notice( sprintf( _n( '%1$d × "%2$s" foi adicionado à sua lista de orçamento.', '%1$d × "%2$s" foram adicionados à sua lista de orçamento.', $quantity, 'woo-orcamento' ), $quantity, get_the_title( $product_id ) ), 'success' );
                }
                wp_redirect( remove_query_arg( [ 'add-to-quote', 'quantity', 'add-to-cart' ] ) );
                exit;
            }
        }

        public function processar_formulario_orcamento() {
            if ( 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['action'] ) && $_POST['action'] === 'enviar_orcamento' && isset($_POST['_wpnonce']) && wp_verify_nonce($_POST['_wpnonce'], 'enviar_orcamento_nonce') ) {
                
                $lista = WC()->session->get('lista_orcamento', []);
                $nova_lista = [];

                if (!empty($lista)) {
                    foreach($lista as $item_key => $item) {
                        if (isset($_POST['remover_item']) && $_POST['remover_item'] == $item_key) continue;
                        if (isset($_POST['quantidades'][$item_key])) {
                            $quantidade = intval($_POST['quantidades'][$item_key]);
                            if ($quantidade > 0) {
                                $item['quantity'] = $quantidade;
                                $nova_lista[$item_key] = $item;
                            }
                        } else {
                             $nova_lista[$item_key] = $item;
                        }
                    }
                }
                
                WC()->session->set('lista_orcamento', $nova_lista);

                if (isset($_POST['atualizar_lista'])) {
                     wc_add_notice(__('Lista de orçamento atualizada.', 'woo-orcamento'), 'success');
                     return;
                }
                
                 if (isset($_POST['submeter_orcamento'])) {
                    $campos_obrigatorios = ['nome_cliente' => 'Nome', 'email_cliente' => 'E-mail', 'telefone_cliente' => 'Telefone'];
                    foreach ($campos_obrigatorios as $campo => $label) {
                        if (empty($_POST[$campo])) {
                            wc_add_notice(sprintf(__('O campo "%s" é obrigatório.', 'woo-orcamento'), $label), 'error');
                            return;
                        }
                    }
                    if (!is_email($_POST['email_cliente'])) {
                        wc_add_notice(__('Por favor, insira um endereço de e-mail válido.', 'woo-orcamento'), 'error');
                        return;
                    }
                    $this->enviar_email_orcamento();
                 }
            }
        }
        
        private function enviar_email_orcamento() {
            $destinatario = get_option('woo_orcamento_email_destinatario', get_option('admin_email'));
            $assunto = sprintf( 'Nova Solicitação de Orçamento - %s', get_bloginfo( 'name' ) );
            $cabecalhos = ['Content-Type: text/html; charset=UTF-8'];
            $dados_cliente = [
                'nome' => sanitize_text_field($_POST['nome_cliente']),
                'email' => sanitize_email($_POST['email_cliente']),
                'telefone' => sanitize_text_field($_POST['telefone_cliente']),
                'mensagem' => sanitize_textarea_field($_POST['mensagem_cliente'])
            ];
            
            // Usaremos um template de e-mail externo para organização
            ob_start();
            
            // Passa as variáveis para o template
            $lista_produtos = WC()->session->get('lista_orcamento', []);
            include( plugin_dir_path( __FILE__ ) . 'includes/email-template.php' );
            
            $corpo_email = ob_get_clean();
            
            $enviado = wp_mail( $destinatario, $assunto, $corpo_email, $cabecalhos );

            if ($enviado) {
                WC()->session->set('lista_orcamento', []);
                $pagina_id = get_option('woo_orcamento_pagina_id');
                $url_redirecionamento = $pagina_id ? get_permalink($pagina_id) : get_home_url();
                wp_redirect(add_query_arg('orcamento-enviado', 'true', $url_redirecionamento));
                exit();
            } else {
                 wc_add_notice(__('Houve um erro ao enviar sua solicitação. Por favor, tente novamente.', 'woo-orcamento'), 'error');
            }
        }

        // --- SHORTCODE ---

        public function renderizar_shortcode_lista( $atts ) {
            ob_start();

            if (isset($_GET['orcamento-enviado']) && $_GET['orcamento-enviado'] === 'true') {
                 echo '<div class="woocommerce-message" role="alert">' . __('Sua solicitação de orçamento foi enviada com sucesso! Entraremos em contato em breve.', 'woo-orcamento') . '</div>';
                 return ob_get_clean();
            }

            wc_print_notices();
            
            $lista_orcamento = WC()->session->get( 'lista_orcamento', [] );

            if ( empty( $lista_orcamento ) ) {
                echo '<p>' . __( 'Sua lista de orçamento está vazia.', 'woo-orcamento' ) . '</p>';
                echo '<a class="button" href="' . get_permalink( wc_get_page_id( 'shop' ) ) . '">' . __( 'Voltar para a loja', 'woo-orcamento' ) . '</a>';
            } else {
                ?>
                <form class="woocommerce" method="post" action="">
                    <input type="hidden" name="action" value="enviar_orcamento">
                    <?php wp_nonce_field('enviar_orcamento_nonce'); ?>

                    <table class="shop_table shop_table_responsive cart">
                        <thead>
                            <tr>
                                <th class="product-thumbnail">&nbsp;</th>
                                <th class="product-name"><?php _e( 'Produto', 'woo-orcamento' ); ?></th>
                                <th class="product-quantity"><?php _e( 'Quantidade', 'woo-orcamento' ); ?></th>
                                <th class="product-remove">&nbsp;</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            foreach ( $lista_orcamento as $item_key => $item ) :
                                $_product = wc_get_product( $item['product_id'] );
                                if ( ! $_product ) continue;
                                ?>
                                <tr class="cart_item">
                                    <td class="product-thumbnail">
                                        <?php echo $_product->get_image(); ?>
                                    </td>
                                    <td class="product-name" data-title="<?php _e( 'Produto', 'woo-orcamento' ); ?>">
                                        <?php echo $_product->get_name(); ?>
                                    </td>
                                    <td class="product-quantity" data-title="<?php _e( 'Quantidade', 'woo-orcamento' ); ?>">
                                        <?php
                                        woocommerce_quantity_input(
                                            [
                                                'input_name'  => "quantidades[{$item_key}]",
                                                'input_value' => $item['quantity'],
                                                'min_value'   => 1,
                                            ],
                                            $_product,
                                            true
                                        );
                                        ?>
                                    </td>
                                    <td class="product-remove">
                                       <button type="submit" class="remove" name="remover_item" value="<?php echo esc_attr($item_key); ?>" title="<?php _e('Remover este item', 'woo-orcamento'); ?>">&times;</button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                     <button type="submit" class="button" name="atualizar_lista" value="<?php _e('Atualizar Lista', 'woo-orcamento'); ?>"><?php _e('Atualizar Lista', 'woo-orcamento'); ?></button>
                    <hr style="margin: 30px 0;">

                    <h3><?php _e( 'Seus Dados para Contato', 'woo-orcamento' ); ?></h3>
                    <p class="form-row form-row-first validate-required">
                        <label for="nome_cliente"><?php _e( 'Nome', 'woo-orcamento' ); ?> <span class="required">*</span></label>
                        <input type="text" class="input-text" name="nome_cliente" id="nome_cliente" required>
                    </p>
                     <p class="form-row form-row-last validate-required validate-email">
                        <label for="email_cliente"><?php _e( 'E-mail', 'woo-orcamento' ); ?> <span class="required">*</span></label>
                        <input type="email" class="input-text" name="email_cliente" id="email_cliente" required>
                    </p>
                    <p class="form-row form-row-wide validate-required validate-phone">
                        <label for="telefone_cliente"><?php _e( 'Telefone', 'woo-orcamento' ); ?> <span class="required">*</span></label>
                        <input type="tel" class="input-text" name="telefone_cliente" id="telefone_cliente" required>
                    </p>
                    <p class="form-row form-row-wide">
                        <label for="mensagem_cliente"><?php _e( 'Mensagem Adicional', 'woo-orcamento' ); ?></label>
                        <textarea name="mensagem_cliente" class="input-text" id="mensagem_cliente" rows="5"></textarea>
                    </p>
                    <p class="form-row">
                        <button type="submit" class="button" name="submeter_orcamento" value="1"><?php _e( 'Enviar Solicitação de Orçamento', 'woo-orcamento' ); ?></button>
                    </p>
                </form>
                <?php
            }
            return ob_get_clean();
        }
    }

    // Inicia o plugin.
    Woo_Orcamento_Plugin::get_instance();
}

