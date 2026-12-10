const { execFileSync } = require('child_process');

const wpPath = process.env.FCE_E2E_WP_PATH || '/Volumes/Projects/wp';

// Runs PHP through WP-CLI; `input` reaches the code as getenv('FCE_E2E_INPUT').
function wpEval(php, input = '') {
    const env = { ...process.env, FCE_E2E_INPUT: input };
    if (process.env.FCE_E2E_FC_TREE) {
        env.FC_TREE = process.env.FCE_E2E_FC_TREE;
    }
    return execFileSync('wp', ['eval', php, '--path=' + wpPath], { env, encoding: 'utf8' }).trim();
}

// Newest published product with 2–6 active one-time, in-stock variations, each with its own SKU and price.
function findVariableProduct() {
    const json = wpEval(`
        global $wpdb;
        $id = $wpdb->get_var("SELECT v.post_id FROM {$wpdb->prefix}fct_product_variations v
            JOIN {$wpdb->posts} p ON p.ID = v.post_id AND p.post_status = 'publish'
            WHERE v.item_status = 'active' AND v.sku <> ''
            GROUP BY v.post_id
            HAVING COUNT(*) BETWEEN 2 AND 6 AND COUNT(DISTINCT v.sku) = COUNT(*) AND COUNT(DISTINCT v.item_price) = COUNT(*)
                AND SUM(v.payment_type <> 'onetime' OR v.stock_status <> 'in-stock') = 0
            ORDER BY v.post_id DESC LIMIT 1");
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, variation_title AS title, sku FROM {$wpdb->prefix}fct_product_variations
            WHERE post_id = %d AND item_status = 'active' ORDER BY serial_index, id", $id));
        echo wp_json_encode(['id' => (int) $id, 'title' => get_the_title($id), 'variations' => $rows]);
    `);
    const product = JSON.parse(json);
    if (!product.id) {
        throw new Error('No published product with 2–6 one-time, in-stock variations that have their own SKUs and prices');
    }
    return product;
}

// Draft page built with Elementor from the given element tree; returns its id.
function makePage(elements) {
    return Number(wpEval(`
        $id = wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'FCE e2e (temp)']);
        update_post_meta($id, '_elementor_edit_mode', 'builder');
        update_post_meta($id, '_elementor_template_type', 'wp-page');
        update_post_meta($id, '_elementor_version', ELEMENTOR_VERSION);
        update_post_meta($id, '_elementor_data', wp_slash(getenv('FCE_E2E_INPUT')));
        echo $id;
    `, JSON.stringify(elements)));
}

function deletePage(id) {
    if (id) {
        wpEval(`wp_delete_post(${Number(id)}, true);`);
    }
}

let seq = 0;
function el(elType, settings = {}, elements = [], widgetType) {
    const node = { id: 'e2e' + (++seq).toString(16).padStart(4, '0'), elType, settings, elements };
    if (widgetType) {
        node.widgetType = widgetType;
    }
    return node;
}

const widget = (type, settings = {}, elements = []) => el('widget', settings, elements, type);
const container = (elements, settings = {}) => el('container', settings, elements);

module.exports = { wpEval, findVariableProduct, makePage, deletePage, widget, container };
