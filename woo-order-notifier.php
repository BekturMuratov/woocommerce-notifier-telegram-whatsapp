<?php
/*
Plugin Name: Woo Order Notifier (локальный тест)
Description: Отправка заказов WooCommerce в Telegram и WhatsApp (360dialog), с настройками в админке. Для локального теста использует HTML для Telegram.
Version: 1.5
Author: Bektur Muratov
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// === 1. Страница настроек в админке ===
add_action('admin_menu', function () {
    add_options_page(
        'Woo Order Notifier',
        'Woo Order Notifier',
        'manage_options',
        'woo-order-notifier',
        'woo_order_notifier_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('woo_order_notifier_options', 'woo_notifier_telegram_token');
    register_setting('woo_order_notifier_options', 'woo_notifier_telegram_chat_id');
    register_setting('woo_order_notifier_options', 'woo_notifier_360dialog_api_key');
});

function woo_order_notifier_settings_page() { ?>
    <div class="wrap">
        <h1>Woo Order Notifier – Настройки</h1>
        <form method="post" action="options.php">
            <?php settings_fields('woo_order_notifier_options'); ?>
            <?php do_settings_sections('woo_order_notifier_options'); ?>

            <h2>Telegram</h2>
            <table class="form-table">
                <tr>
                    <th><label for="woo_notifier_telegram_token">Bot Token</label></th>
                    <td><input type="text" id="woo_notifier_telegram_token" name="woo_notifier_telegram_token" value="<?php echo esc_attr(get_option('woo_notifier_telegram_token')); ?>" class="regular-text"></td>
                </tr>
                <tr>
                    <th><label for="woo_notifier_telegram_chat_id">Chat ID</label></th>
                    <td><input type="text" id="woo_notifier_telegram_chat_id" name="woo_notifier_telegram_chat_id" value="<?php echo esc_attr(get_option('woo_notifier_telegram_chat_id')); ?>" class="regular-text"></td>
                </tr>
            </table>

            <h2>WhatsApp (360dialog)</h2>
            <table class="form-table">
                <tr>
                    <th><label for="woo_notifier_360dialog_api_key">360dialog API Key</label></th>
                    <td><input type="text" id="woo_notifier_360dialog_api_key" name="woo_notifier_360dialog_api_key" value="<?php echo esc_attr(get_option('woo_notifier_360dialog_api_key')); ?>" class="regular-text"></td>
                </tr>
            </table>

            <?php submit_button(); ?>
        </form>
    </div>
<?php }

// === 2. Хук на оформление заказа ===
add_action('woocommerce_thankyou', 'woo_order_notifier_send', 10, 1);

function woo_order_notifier_send($order_id) {
    if (!$order_id) return;
    $order = wc_get_order($order_id);

    // Формируем сообщение HTML для Telegram
    $message = "<b>🛒 Новый заказ №{$order->get_id()}</b>\n\n";
    $message .= "<b>👤 Имя:</b> " . $order->get_billing_first_name() . "\n";
    $message .= "<b>📞 Телефон:</b> " . $order->get_billing_phone() . "\n";
    $message .= "<b>📧 Email:</b> " . $order->get_billing_email() . "\n\n";
    $message .= "<b>📦 Товары:</b>\n";

    foreach ($order->get_items() as $item_id => $item) {
        $product_name = $item->get_name();
        $quantity = $item->get_quantity();
        $subtotal = $item->get_total();

        $message .= "▪️ <b>{$product_name}</b> x{$quantity} — {$subtotal} " . get_woocommerce_currency() . "\n";

        $attributes = $item->get_formatted_meta_data();
        if (!empty($attributes)) {
            foreach ($attributes as $meta) {
                $message .= "   └ {$meta->display_key}: {$meta->display_value}\n";
            }
        }
    }

    $message .= "\n<b>💰 Итого:</b> " . $order->get_total() . " " . get_woocommerce_currency();

    // Отправка Telegram
    woo_order_notifier_send_to_telegram($message);

    // Отправка WhatsApp (360dialog)
    woo_order_notifier_send_to_whatsapp($order->get_billing_phone(), $message);
}

// === 3. Telegram ===
function woo_order_notifier_send_to_telegram($text) {
    $token   = get_option('woo_notifier_telegram_token');
    $chat_id = get_option('woo_notifier_telegram_chat_id');
    if (!$token || !$chat_id) return;

    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $args = [
        'body' => [
            'chat_id'    => $chat_id,
            'text'       => $text,
            'parse_mode' => 'HTML',
        ]
    ];

    $response = wp_remote_post($url, $args);
    error_log(print_r($response, true)); // Логирование для локалки
}

// === 4. WhatsApp (360dialog) ===
function woo_order_notifier_send_to_whatsapp($phone, $text) {
    $api_key = get_option('woo_notifier_360dialog_api_key');
    if (!$api_key || empty($phone)) return;

    // Очищаем номер (убираем +, пробелы и прочее)
    $to = preg_replace('/\D+/', '', $phone);

    $url = "https://waba.360dialog.io/v1/messages";
    $args = [
        'headers' => [
            'Authorization' => 'Bearer ' . $api_key,
            'Content-Type'  => 'application/json',
        ],
        'body' => json_encode([
            "to"   => $to,
            "type" => "text",
            "text" => [
                "body" => $text
            ]
        ]),
    ];

    $response = wp_remote_post($url, $args);
    error_log(print_r($response, true));
}
