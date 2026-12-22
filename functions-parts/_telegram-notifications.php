<?php

/**
 * Telegram-нотифікації про заявки з форм Contact Form 7.
 *
 * Хук flamingo_add_inbound спрацьовує, коли Flamingo зберігає вхідне повідомлення.
 * На цей момент CF7 уже перевірив заявку на спам ($args['spam']), а
 * WPCF7_Submission ще доступний — тож відправляємо в Telegram назву форми
 * (заголовком) і тіло листа з вкладки «Mail» форми (те саме, що приходить на пошту).
 *
 * Налаштування — константи в wp-config.php (не в репозиторії):
 *   KM_TG_BOT_TOKEN — токен бота;
 *   KM_TG_CHAT_ID   — id групи (для t.me/c/XXXX — це -100XXXX);
 *   KM_TG_THREAD_ID — id гілки (topic), необов'язково.
 * Без KM_TG_BOT_TOKEN / KM_TG_CHAT_ID нічого не відправляється.
 */

add_filter('flamingo_add_inbound', 'km_telegram_notify_inbound');

function km_telegram_notify_inbound($args)
{
    if (!empty($args['spam'])) {
        return $args;
    }

    if (!defined('KM_TG_BOT_TOKEN') || !defined('KM_TG_CHAT_ID')) {
        return $args;
    }

    try {
        // Немає сабміту CF7 — це інший канал Flamingo (коментарі, користувачі).
        if (!class_exists('WPCF7_Submission') || !function_exists('wpcf7_mail_replace_tags')) {
            return $args;
        }

        $submission = WPCF7_Submission::get_instance();
        $contact_form = $submission ? $submission->get_contact_form() : null;

        if (!$contact_form) {
            return $args;
        }

        $mail = (array) $contact_form->prop('mail');

        $body = wpcf7_mail_replace_tags($mail['body'] ?? '', [
            'exclude_blank' => !empty($mail['exclude_blank']),
        ]);

        if (!empty($mail['use_html'])) {
            $body = preg_replace('#<br\s*/?>|</p>|</div>|</li>|</tr>#i', "\n", $body);
            $body = wp_strip_all_tags($body);
        }

        $body = trim(wp_specialchars_decode($body, ENT_QUOTES));
        $body = preg_replace("/\n{3,}/", "\n\n", $body);

        // Заголовок — назва форми в CF7, а не тема листа: теми листів у формах
        // однакові («Замовлення …»), і в Telegram не можна було розрізнити тип заявки.
        // 🛒 — є товар (форма замовлення), 📩 — звичайне звернення.
        $product_name = $submission->get_posted_data('product-name');
        $icon = check(is_array($product_name) ? implode('', $product_name) : $product_name) ? '🛒' : '📩';
        $subject = $icon . ' ' . $contact_form->title();

        if (mb_strlen($body) > 3800) {
            $body = mb_substr($body, 0, 3800) . '…';
        }

        $text = '';

        if (($args['status'] ?? '') === 'mail_failed') {
            $text .= "⚠️ Лист на пошту не надіслано\n\n";
        }

        $text .= '<b>' . htmlspecialchars($subject, ENT_NOQUOTES, 'UTF-8') . '</b>';

        if (check($body)) {
            $text .= "\n\n" . htmlspecialchars($body, ENT_NOQUOTES, 'UTF-8');
        }

        km_telegram_send_message($text);
    } catch (\Throwable $e) {
        error_log('[telegram] ' . $e->getMessage());
    }

    return $args;
}

/**
 * Відправляє повідомлення (parse_mode HTML) у групу/гілку з wp-config.php.
 * Помилки лише логуються — заявка в будь-якому разі зберігається.
 */
function km_telegram_send_message($text)
{
    $payload = [
        'chat_id' => KM_TG_CHAT_ID,
        'text' => $text,
        'parse_mode' => 'HTML',
        'link_preview_options' => ['is_disabled' => true],
    ];

    if (defined('KM_TG_THREAD_ID') && (int) KM_TG_THREAD_ID > 0) {
        $payload['message_thread_id'] = (int) KM_TG_THREAD_ID;
    }

    $response = wp_remote_post('https://api.telegram.org/bot' . KM_TG_BOT_TOKEN . '/sendMessage', [
        'timeout' => 5,
        'headers' => ['Content-Type' => 'application/json'],
        'body' => wp_json_encode($payload),
    ]);

    if (is_wp_error($response)) {
        error_log('[telegram] ' . $response->get_error_message());
        return false;
    }

    $result = json_decode(wp_remote_retrieve_body($response), true);

    if (empty($result['ok'])) {
        error_log('[telegram] ' . wp_remote_retrieve_response_code($response) . ' ' . ($result['description'] ?? 'unknown error'));
        return false;
    }

    return true;
}
