<?php
namespace Geweb\AISearch;

defined('ABSPATH') || exit;

/**
 * WordPress integration class
 *
 * Handles admin interface, AJAX endpoints, and WordPress hooks
 */
class WP {
    /**
     * Constructor - registers WordPress hooks
     */
    public function __construct() {
        add_action('admin_menu', [$this, 'adminMenu']);
        add_action('admin_post_geweb_save', [$this, 'saveSettings']);

        add_action('wp_ajax_geweb_search', [$this, 'ajaxSearch']);
        add_action('wp_ajax_nopriv_geweb_search', [$this, 'ajaxSearch']);

        add_action('wp_ajax_geweb_ai_chat', [$this, 'ajaxAiChat']);
        add_action('wp_ajax_nopriv_geweb_ai_chat', [$this, 'ajaxAiChat']);

        add_action('wp_ajax_geweb_get_nonce', [$this, 'ajaxGetNonce']);
        add_action('wp_ajax_nopriv_geweb_get_nonce', [$this, 'ajaxGetNonce']);

        add_action('wp_enqueue_scripts', [$this, 'enqueueScripts']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminScripts']);

        add_action('wp_footer', [$this, 'renderModals']);

        // Initialize HTML2MD hooks
        new HTML2MD();
    }

    /**
     * Register admin menu
     *
     * @return void
     */
    public function adminMenu(): void {
        add_options_page(
            'Geweb AI Search',
            'Geweb AI Search',
            'manage_options',
            'geweb-ai-search',
            [$this, 'renderOptionsPage']
        );
    }

    /**
     * Save plugin settings
     *
     * @return void
     */
    public function saveSettings(): void {
        check_admin_referer('geweb_ai_search_save_settings');

        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }

        // Save API Key
        if (!empty($_POST['geweb_api_key'])) {
            $encryption = new Encryption();
            $encryption->saveApiKey(sanitize_text_field(wp_unslash($_POST['geweb_api_key'])));

            // Create store if doesn't exist or if forced
            $gemini = new Gemini();
            if (empty($gemini->getStoreData()) || isset($_POST['geweb_ai_search_create_store'])) {
                $gemini->createStore();
            }
        }

        // Save Post Types
        if (isset($_POST['geweb_ai_search_post_types']) && is_array($_POST['geweb_ai_search_post_types'])) {
            $postTypes = array_map('sanitize_key', wp_unslash($_POST['geweb_ai_search_post_types']));
            update_option('geweb_aisearch_post_types', $postTypes);
        } else {
            update_option('geweb_aisearch_post_types', []);
        }

        // Save Model
        if (isset($_POST['geweb_ai_search_model']) && is_string($_POST['geweb_ai_search_model'])) {
            $model = sanitize_text_field(wp_unslash($_POST['geweb_ai_search_model']));
            $gemini = new Gemini();
            if ($model !== '' && in_array($model, $gemini->getModels(), true)) {
                update_option('geweb_aisearch_model', $model);
            }
        }

        wp_safe_redirect(wp_get_referer());
        exit;
    }

    /**
     * Render options page
     *
     * @return void
     */
    public function renderOptionsPage(): void {
        $gemini = new Gemini();
        $storeEnabled = !empty($gemini->getStoreData());
            
        $models = $gemini->getModels();
        $selectedModel = $gemini->getModel();

        $postTypes = get_option('geweb_aisearch_post_types', []);
        $allPostTypes = get_post_types(['public' => true], 'objects');
        ?>
        <div class="wrap">
            <h1>Geweb AI Search</h1>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="geweb_save">
                <?php wp_nonce_field('geweb_ai_search_save_settings'); ?>

                <table class="form-table">
                    <tr>
                        <th><label for="geweb_api_key">API Key:</label></th>
                        <td>
                            <input type="password" id="geweb_api_key" name="geweb_api_key" placeholder="<?php echo esc_attr($storeEnabled ? 'API Key is set' : 'Enter API Key'); ?>" class="regular-text">
                            <p class="description">Get your API key from <a href="https://aistudio.google.com/app/api-keys" target="_blank">Google AI Studio</a></p>
                        </td>
                    </tr>

                    <tr>
                        <th><label for="geweb_ai_search_model">Select Model:</label></th>
                        <td>
                            <select name="geweb_ai_search_model" id="geweb_ai_search_model">
                                <?php if (!in_array($selectedModel, $models, true)): ?>
                                    <option value="" selected><?php echo esc_html($selectedModel); ?></option>
                                <?php endif; ?>
                                <?php foreach ($models as $model): ?>
                                    <option value="<?php echo esc_attr($model); ?>" <?php selected($selectedModel, $model); ?>>
                                        <?php echo esc_html($model); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>

                    <tr>
                        <th>Select Post Types for AI Search:</th>
                        <td>
                            <?php foreach ($allPostTypes as $postType): ?>
                            <p>
                                <label>
                                    <input type="checkbox" name="geweb_ai_search_post_types[]" value="<?php echo esc_attr($postType->name); ?>"
                                        <?php checked(in_array($postType->name, $postTypes), true); ?>>
                                    <?php echo esc_html($postType->label); ?>
                                </label>
                            </p>
                            <?php endforeach; ?>
                        </td>
                    </tr>

                    <?php if($storeEnabled): ?>
                        <tr>
                            <th>File Store Created:</th>
                            <td>
                                <label for="geweb_ai_search_create_store">
                                    <input type="checkbox" id="geweb_ai_search_create_store" name="geweb_ai_search_create_store" value="1" />
                                    Create a New Store
                                </label>
                                <p class="description">To create a new store, re-enter your API key. The previous store and its documents remain in Google. Generate the library to index content in the new store.</p>
                            </td>
                        </tr>
                        <?php
                            if (!empty($postTypes)) {
                                HTML2MD::renderButton();
                            }
                        endif;
                    ?>
                </table>

                <p class="submit">
                    <input type="submit" class="button-primary" value="Save Settings">
                </p>
            </form>
        </div>
        <?php
    }

    /**
     * AJAX: Standard WordPress search (autocomplete)
     *
     * @return void
     */
    public function ajaxSearch(): void {
        check_ajax_referer('geweb_ai_search_search', 'nonce');

        $query = sanitize_text_field(wp_unslash($_POST['query'] ?? ''));
        $query_len = strlen($query);

        if ($query_len > 50 || $query_len < 3) {
            wp_send_json_error();
        }

        $results = [];

        $wpQuery = new \WP_Query([
            'post_type' => get_option('geweb_aisearch_post_types', ['post']),
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => 10,
            's' => $query
        ]);
        if ($wpQuery->have_posts()) {
            while ($wpQuery->have_posts()) {
                $wpQuery->the_post();
                $results[] = [
                    'url' => get_permalink(get_the_ID()),
                    'title' => get_the_title()
                ];
            }
        }
        wp_reset_postdata();

        wp_send_json_success($results);
    }

    /**
     * AJAX: AI-powered search
     *
     * @return void
     */
    public function ajaxAiChat(): void {
        check_ajax_referer('geweb_ai_search_search', 'nonce');

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each array element is sanitized in the foreach loop below
        $rawMessages = isset($_POST['messages']) && is_array($_POST['messages']) ? wp_unslash($_POST['messages']) : [];
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if (empty($rawMessages)) {
            wp_send_json_error(['message' => 'No messages provided']);
        }

        $messages = [];
        foreach ($rawMessages as $rawMessage) {
            if (!is_array($rawMessage) || !isset($rawMessage['role'], $rawMessage['content']) ||
                !is_string($rawMessage['role']) || !is_string($rawMessage['content'])) {
                wp_send_json_error(['message' => 'Invalid user message.']);
                return;
            }
            $messages[] = [
                'role' => sanitize_text_field($rawMessage['role']),
                'content' => sanitize_textarea_field($rawMessage['content']),
            ];
        }

        $history = '[]';
        if (isset($_POST['history'])) {
            if (!is_string($_POST['history'])) {
                wp_send_json_error(['message' => 'Invalid chat history. Reload this page to start a new conversation.']);
                return;
            }
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON steps are validated by Gemini; text sanitation would corrupt signatures.
            $history = wp_unslash($_POST['history']);
        }

        try {
            $gemini = new Gemini();
            $result = $gemini->search($messages, $history);
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
            return;
        }
        wp_send_json_success($result);
    }

    /**
     * AJAX: Get fresh nonce (for cache compatibility)
     *
     * @return void
     */
    public function ajaxGetNonce(): void {
        wp_send_json_success([
            'nonce' => wp_create_nonce('geweb_ai_search_search')
        ]);
    }

    /**
     * Enqueue frontend scripts and styles
     *
     * @return void
     */
    public function enqueueScripts(): void {
        wp_enqueue_script(
            'geweb-ai-search',
            GEWEB_AI_SEARCH_URL . 'assets/script.js',
            ['jquery'],
            GEWEB_AI_SEARCH_VERSION,
            true
        );

        wp_enqueue_style(
            'geweb-ai-search',
            GEWEB_AI_SEARCH_URL . 'assets/styles.css',
            [],
            GEWEB_AI_SEARCH_VERSION
        );

        wp_localize_script('geweb-ai-search', 'geweb_aisearch', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'chat_thinking' => 'Thinking...',
            'chat_error' => 'Unable to get a response. Please try again.',
            'chat_connection_error' => 'Connection error. Please try again.',
            'chat_invalid_response' => 'Invalid response from AI. Reload this page and try again.',
        ]);
    }

    /**
     * Enqueue backtend scripts and styles
     *
     * @return void
     */
    public function enqueueAdminScripts(): void {
        wp_enqueue_script(
            'geweb-ai-search-admin',
            GEWEB_AI_SEARCH_URL . 'assets/admin.js',
            ['jquery'],
            GEWEB_AI_SEARCH_VERSION,
            true
        );

        wp_localize_script('geweb-ai-search-admin', 'gewebAisearchAdmin', [
            'generateLibraryNonce' => wp_create_nonce('geweb_ai_search_generate_library'),
        ]);
    }

    /**
     * Render modal windows in footer
     *
     * @return void
     */
    public function renderModals(): void {
        ?>
        <dialog id="geweb-search-modal" class="geweb-aisearch-modal-window">
            <div class="modal-header">
                <input id="geweb-search-text" type="text" placeholder="<?php echo esc_attr(apply_filters('geweb_aisearch_search_placeholder', 'Type here what you are looking for...')); ?>">
                <button class="basic-button ask-ai" type="button" disabled><?php echo esc_html(apply_filters('geweb_aisearch_ask_ai_button_text', 'Ask AI')); ?></button>
                <div class="close"></div>
            </div>
            <div class="results-box" id="geweb-autocomplete-results"></div>
        </dialog>
        <dialog id="geweb-ai-modal" class="geweb-aisearch-modal-window">
            <div class="modal-header">
                <strong class="ai-assistant-title"><?php echo esc_html(apply_filters('geweb_aisearch_ai_modal_title', 'AI Assistant')); ?></strong>
                <div class="close"></div>
            </div>
            <div class="answer-box"></div>
            <div class="question-box">
                <textarea id="geweb-ai-query-display" placeholder="<?php echo esc_attr(apply_filters('geweb_aisearch_ai_textarea_placeholder', 'Ask AI a question...')); ?>"></textarea>
                <button id="geweb-ask-ai-submit" class="btn" type="submit" disabled></button>
            </div>
        </dialog>
        <?php
    }
}
?>
