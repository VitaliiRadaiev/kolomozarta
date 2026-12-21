<?php
function arrays_have_common_element(array $array1, array $array2): bool
{
    return !empty(array_intersect($array1, $array2));
}

function build_menu_hierarchy($items, $parent = 0)
{
    $menu = array();
    foreach ($items as $item) {
        if ($item->menu_item_parent == $parent) {
            $children = build_menu_hierarchy($items, $item->ID);
            if ($children) {
                $item->children = $children;
            }
            $menu[] = $item;
        }
    }
    return $menu;
}

function render_menu_link($menu, $classes = '', $attr = '')
{
    $icon = get_field('icon', $menu->ID);

    if (check($icon)) {
        $classes = trim($classes . ' has-icon');
    }
?>
    <a href="<?= $menu->url ?>" target="<?= $menu->target ? '_blank' : '_self' ?>" <?= $attr ?> class="<?= $classes ?>">
        <?php if (check($icon)) : ?>
            <?= get_image($icon, 'menu-item__icon', false, 'thumbnail', [
                'sizes'   => '20px',
                'loading' => 'lazy',
                'alt'     => '',
            ]) ?>
        <?php endif; ?>
        <?= $menu->title ?>
    </a>
<?php
}

function get_image($image_id, $classes = '', $echo = true, $size = 'full', $attributes = [])
// thumbnail, medium, large, full
{

    if ($image_id) {
        $image_html = wp_get_attachment_image(
            $image_id,
            $size,
            false,
            array_merge(
                ['class' => $classes],
                [
                    'sizes' => '
                        (max-width: 480px) 100vw,
                        (max-width: 768px) 120vw,
                        (max-width: 1024px) 150vw,
                        2048px'
                ],
                $attributes
            )
        );

        if ($echo) {
            echo $image_html;
        } else {
            return $image_html;
        }
    } else {
        return false;
    }
}

function check($var)
{
    if (is_string($var)) {
        $var = trim($var);
    }

    return $var && isset($var) && !empty($var);
}

function add_inner_wrap_to_li($text)
{
    $value = preg_replace('/<li([^>]*)>(.*?)<\/li>/is', '<li$1><div>$2</div></li>', $text);

    return $value;
}

function get_section_id($data)
{
    return (isset($data['section_utils']) && isset($data['section_utils']['id']) && check($data['section_utils']['id'])) ? 'id="' . $data['section_utils']['id'] . '"' : '';
}

function get_part_path($file_name)
{
    return 'templates/parts/' . $file_name;
}

function get_section_space_top($data)
{
    return 'section-space-top-' . $data['section_utils']['space_top'];
}

function get_section_padding($data)
{
    $padding_top = $data['padding_top'] ?? 'md';
    $padding_bottom = $data['padding_bottom'] ?? 'md';
    return 'section-padding-top-' . $padding_top . ' ' . 'section-padding-bottom-' . $padding_bottom;
}

function get_faq_schema(array $items)
{
    $entities = array_map(function ($item) {
        return [
            '@type'          => 'Question',
            'name'           => wp_strip_all_tags($item['name'] ?? ''),
            'acceptedAnswer' => [
                '@type' => 'Answer',
                'text'  => strip_tags($item['text'] ?? '', '<p><br><ul><ol><li><b><strong><i><em><a>'),
            ],
        ];
    }, $items);

    $schema = [
        '@context'   => 'https://schema.org',
        '@type'      => 'FAQPage',
        'mainEntity' => $entities,
    ];

    return '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>';
}

function get_space_top($value)
{
    return 'style="--space-top:' . ((int) $value) . 'px;"';
}

/**
 * Рендерить форму Contact Form 7.
 *
 * $form_id — ID поста форми (ACF post_object з налаштувань теми). Якщо не задано
 * або форму не знайдено, використовується $fallback_shortcode: CF7 шукає форму
 * спочатку за hash з `id`, потім за `title` — тож на іншому оточенні (прод),
 * де hash інший, форма знайдеться за назвою.
 */
function get_cf7_form($form_id, $fallback_shortcode = '')
{
    if (check($form_id) && function_exists('wpcf7_contact_form')) {
        $form = wpcf7_contact_form((int) $form_id);

        if ($form) {
            return do_shortcode($form->shortcode());
        }
    }

    return check($fallback_shortcode) ? do_shortcode($fallback_shortcode) : '';
}
