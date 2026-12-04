<?php

namespace FluentCartElementorBlocks\App\Modules\Integrations\Elementor\Support;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The core Tabs block's title rules and its tabs filter rules, which core keeps private to its block: keep them in
 * step with it.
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

    /**
     * Core's fluent_cart/tabs/items filter, with the core block's rules for what comes back: add a tab as
     * ['title', 'content'], move, rename or remove a saved ['title', 'html'] one.
     *
     * @param array[] $tabs  The saved tabs: each ['title' => row title HTML, 'html' => the tab's HTML].
     * @param array[] $saved Each saved tab's row 'title', 'header' HTML and 'hidden' classes, by md5 of its HTML.
     * @return array[] The tabs to print: each ['title' => row title HTML, 'html' => the tab's HTML, 'hidden' => classes].
     */
    public static function filterTabs(array $tabs, array $context, array $saved): array
    {
        $tabs = apply_filters('fluent_cart/tabs/items', $tabs, $context);

        $printed = [];
        foreach ((array) $tabs as $tab) {
            // Anything but the two shapes above is skipped, so a wrong value cannot break the page.
            if (!is_array($tab)) {
                continue;
            }
            if (isset($tab['content']) && is_string($tab['content'])) {
                $tab = self::newTab(is_string($tab['title'] ?? null) ? $tab['title'] : '', $tab['content']);
            }
            if (isset($tab['title'], $tab['html']) && is_string($tab['title']) && is_string($tab['html'])
                && self::hasTitle($tab['title']) && $tab['html'] !== '') {
                $printed[] = self::renamed($tab['title'], $tab['html'], $saved[md5($tab['html'])] ?? null);
            }
        }

        return $printed;
    }

    // The first tab is open in the HTML, so it shows before the script runs and without it.
    public static function openTab(string $html): string
    {
        return (string) preg_replace('#^(\s*<div\b[^>]*?(?<![\w-])class="(?:[^"]*\s)?)fct-tab(?=[\s"])#i', '$1fct-tab is-active', $html, 1);
    }

    // A saved tab whose title a listener changed: the new title goes in the row and in the tab's own header
    // (the accordion shows it), with the same title rules.
    private static function renamed(string $title, string $html, ?array $saved): array
    {
        if (!$saved) {
            return ['title' => $title, 'html' => $html, 'hidden' => ''];
        }

        if ($saved['title'] !== $title) {
            $header = '<div class="fct-tab__header">' . $saved['header'] . '</div>';
            $at = strpos($html, $header);
            if ($at !== false) {
                $html = substr_replace($html, '<div class="fct-tab__header">' . self::stripLinks($title) . '</div>', $at, strlen($header));
            }
            $title = self::rowTitle(self::stripLinks($title));
        }

        return ['title' => $title, 'html' => $html, 'hidden' => $saved['hidden']];
    }

    // A tab added through the filter, with the same markup as a saved tab and core's title rules.
    private static function newTab(string $title, string $content): array
    {
        if (!self::hasTitle($title)) {
            return [];
        }

        return [
            'title' => self::rowTitle(self::stripLinks($title)),
            'html'  => '<div class="fct-tab"><div class="fct-tab__header">' . self::stripLinks($title) . '</div>'
                . '<div class="fct-tab__content">' . $content . '</div></div>',
        ];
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
