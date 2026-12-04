<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Tabs block's title rules, which core keeps private to its block: keep them in step with it.
 * The look and the script are core's own fluent-cart-tabs files.
 */
class TabsMarkup
{
    // Attributes that point to an element by its id.
    const ID_REFERENCES = [
        'for', 'aria-labelledby', 'aria-describedby', 'aria-controls', 'aria-owns', 'aria-details',
        'aria-errormessage', 'aria-activedescendant', 'list', 'form', 'headers',
    ];

    // Text or something drawn (media, an embed, a background image or colour) is a title a visitor can click;
    // an empty tag or a lone space is not.
    public static function hasTitle(string $html): bool
    {
        if (preg_match('#<(?:img|svg|video|audio|iframe|picture|canvas|object|embed)\b#i', $html)) {
            return true;
        }

        if (preg_match('#\brole\s*=\s*["\']img["\']|\bstyle\s*=\s*["\'][^"\']*background(?:-image|-color)?\s*:|\bhas-[a-z0-9-]+-background-color\b#i', $html)) {
            return true;
        }

        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES, 'UTF-8');

        return trim($text, " \t\n\r\0\x0B\xC2\xA0") !== '';
    }

    // The title becomes a role="button" control; a link inside it would break keyboard use.
    // Only link tags go: the text stays.
    public static function stripLinks(string $html): string
    {
        return (string) preg_replace('#</?a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>#i', '', $html);
    }

    // The row is a second copy of each title, so its ids get a "-row" ending and none is repeated on the
    // page. The copy's own references follow (a label's for, aria-*, an SVG's url(#…) and href="#…").
    public static function rowTitle(string $html): string
    {
        // The tag processor is WordPress 6.2+ and the add-on allows 6.0: without it the copy keeps its ids.
        if (!class_exists('\WP_HTML_Tag_Processor')) {
            return $html;
        }

        $ids = [];
        $find = new \WP_HTML_Tag_Processor($html);
        while ($find->next_tag()) {
            $id = $find->get_attribute('id');
            if (is_string($id) && $id !== '') {
                $ids[$id] = $id . '-row';
            }
        }

        if (!$ids) {
            return $html;
        }

        $tags = new \WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            $id = $tags->get_attribute('id');
            if (is_string($id) && isset($ids[$id])) {
                $tags->set_attribute('id', $ids[$id]);
            }

            foreach (self::ID_REFERENCES as $name) {
                $value = $tags->get_attribute($name);
                if (!is_string($value) || $value === '') {
                    continue;
                }

                $refs = preg_split('/\s+/', trim($value));
                foreach ($refs as $i => $ref) {
                    if (isset($ids[$ref])) {
                        $refs[$i] = $ids[$ref];
                    }
                }
                $tags->set_attribute($name, implode(' ', $refs));
            }

            foreach ((array) $tags->get_attribute_names_with_prefix('') as $name) {
                $value = $tags->get_attribute($name);
                if (!is_string($value)) {
                    continue;
                }

                if (($name === 'href' || $name === 'xlink:href') && isset($ids[substr($value, 1)]) && strpos($value, '#') === 0) {
                    $tags->set_attribute($name, '#' . $ids[substr($value, 1)]);
                } elseif (strpos($value, 'url(') !== false) {
                    $updated = preg_replace_callback('/url\(\s*([\'"]?)#([^\'")\s]+)\1\s*\)/', function ($match) use ($ids) {
                        return isset($ids[$match[2]]) ? 'url(' . $match[1] . '#' . $ids[$match[2]] . $match[1] . ')' : $match[0];
                    }, $value);
                    if ($updated !== $value) {
                        $tags->set_attribute($name, $updated);
                    }
                }
            }
        }

        return $tags->get_updated_html();
    }
}
