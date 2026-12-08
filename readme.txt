=== Geweb AI Search ===
Contributors: gavrilovweb
Tags: search, ai, gemini, artificial intelligence, semantic search
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.2.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
Text Domain: geweb-ai-search

AI-powered search for WordPress using Google Gemini. Smart answers, source links, and instant autocomplete — all in one modal.

== Description ==

Live demo: https://aisearch.mygeweb.com/

Geweb AI Search transforms your WordPress search into an intelligent assistant powered by Google Gemini AI. Instead of returning a plain list of matching posts, it understands the user's question and provides a direct, contextual answer — along with links to the source pages.

The plugin intercepts the standard WordPress search form and opens a modal with two modes: instant autocomplete suggestions (via WP_Query) and a full AI chat powered by Google Gemini File Search.

= Key Features =

* **AI-Powered Answers** — Uses Google Gemini File Search to find relevant content and generate natural-language answers
* **Conversation History** — Users can ask follow-up questions; the context is maintained across the session
* **Source Attribution** — Every AI answer includes links to the pages it was based on
* **Instant Autocomplete** — Traditional keyword search with live suggestions while typing
* **Automatic Indexing** — Posts are automatically uploaded to Gemini when published or updated
* **Bulk Library Generation** — Index all existing content with one click and a live progress indicator
* **Multiple AI Models** — Choose from Gemini 3 models, with Gemini 3.5 Flash-Lite as the default
* **Multiple Post Types** — Index any public post type: posts, pages, or custom post types
* **Secure API Key Storage** — API key is encrypted with libsodium before being stored in the database

= How It Works =

1. The plugin converts your WordPress posts to Markdown format (with URL and title in frontmatter)
2. Each document is uploaded to a Google Gemini File Search Store
3. When a user submits a search query, the Gemini Interactions API searches the indexed documents and generates an answer
4. The answer is displayed in a chat modal along with source links

Conversation steps, including thought and File Search signatures, are kept in browser memory and resent with follow-up questions. Requests use `store=false`; the plugin does not save Interaction objects for later retrieval. Closing the dialog preserves the conversation; reloading the page clears it.

= Third-Party Services =

This plugin connects to the **Google Gemini API** to index your content and answer user queries.

* Chat endpoint: POST https://generativelanguage.googleapis.com/v1/interactions
* Indexing endpoints: https://generativelanguage.googleapis.com/v1beta/ and https://generativelanguage.googleapis.com/upload/v1beta/
* Terms of Service: https://ai.google.dev/gemini-api/terms
* Privacy Policy: https://policies.google.com/privacy

**Data sent to Google:**

* Your post content (title and body), converted to Markdown, is uploaded to Gemini for indexing
* User questions and previous conversation steps (including model outputs and tool signatures) are sent to Gemini to generate answers

Chat requests use `store=false` without `previous_interaction_id`. The plugin does not persist conversations in WordPress or browser storage. Google's handling of requests remains subject to its terms and privacy policy.

By using this plugin you agree to Google's Terms of Service and Privacy Policy. You are responsible for the content you index.

= Requirements =

* PHP 7.4 or higher with DOM and XML. WordPress provides a fallback for the Sodium extension.
* WordPress 6.0 or higher
* Google Gemini API key (free tier available at https://aistudio.google.com/app/apikey)

== Installation ==

= Automatic Installation =

1. Go to **Plugins → Add New**
2. Search for "Geweb AI Search"
3. Click **Install Now**, then **Activate**

= Manual Installation =

1. Download the plugin ZIP file
2. Go to **Plugins → Add New → Upload Plugin**
3. Select the ZIP file and click **Install Now**
4. Activate the plugin

= Configuration =

1. Go to **Settings → Geweb AI Search**
2. Enter your Google Gemini API key — get one free at https://aistudio.google.com/app/apikey
3. Select the AI model (recommended: gemini-3.5-flash-lite for most sites)
4. Choose which post types to index
5. Click **Save Settings** — this will create a Gemini File Search Store automatically
6. Click **Generate Library** to index all existing published content
7. Your visitors can now use AI-powered search on your site

== Frequently Asked Questions ==

= Is it free? =

The plugin itself is free and open source (GPLv2). The Google Gemini API has a generous free tier — check current limits and pricing at https://ai.google.dev/pricing.

= What content is sent to Google? =

The title and body of your published posts and pages are converted to Markdown and uploaded to Google Gemini for indexing. User questions and previous conversation steps, including model outputs and tool signatures, are sent to Gemini to generate answers. Questions may contain information entered by visitors. Chat requests use `store=false`; the plugin keeps conversation history only in the current page's memory.

= Does it work with WooCommerce products? =

Yes. Select "Products" in the post types settings and regenerate the library. Customers can then ask questions about your products and get AI-generated answers.

= Does it work with custom post types? =

Yes, any public post type registered in WordPress can be selected for indexing.

= What happens when I update a post? =

The plugin automatically re-indexes the post when it is saved as published. If the post is unpublished or deleted, the corresponding document is removed from Gemini.

= What happens if the API quota is exceeded? =

The AI search will return an error. The standard autocomplete search will continue to work normally since it uses WordPress's built-in search.

= Which Gemini models are supported? =

The built-in list includes gemini-3.5-flash-lite (default), gemini-3.6-flash, and gemini-3.8-flash. Availability depends on your Google project and Google's model lifecycle. Gemini 3 models use structured JSON answers with source links.

Gemini 2.5 Flash and Pro are no longer offered in the built-in list. Existing saved selections are preserved and use plain text answers. From December 1, 2026, Google redirects gemini-2.5-flash to gemini-3.5-flash-lite and gemini-2.5-pro to gemini-3.8-flash. See https://aistudio.google.com/docs/deprecations.

= Do I need to re-index after upgrading to 2.2.0? =

No. The existing File Search Store, indexed documents, API key, and model selection are preserved. Reload already-open chat pages after upgrading to load the new conversation format.

== Customization ==

= How do I customize the AI behavior? =

You can modify the AI system instruction and available models:

`
// Customize AI system instruction
add_filter('geweb_aisearch_gemini_system_instruction', function($instruction) {
    return $instruction . "\nAlways respond in a friendly, conversational tone.";
});

// Limit available models in settings
add_filter('geweb_aisearch_gemini_models', function($models) {
    return ['gemini-3.5-flash-lite', 'gemini-3.8-flash'];
});
`

Available filters:
* `geweb_aisearch_gemini_system_instruction` - Modify AI prompt/behavior
* `geweb_aisearch_gemini_models` - Customize available model list in settings

= How do I translate the interface texts? =

You can customize all search interface labels using filters in your theme's functions.php:

`
// Customize search placeholder
add_filter('geweb_aisearch_search_placeholder', function($text) {
    return 'What would you like to know?';
});

// Customize "Ask AI" button text
add_filter('geweb_aisearch_ask_ai_button_text', function($text) {
    return 'Ask Pythia';
});

// Customize AI modal title
add_filter('geweb_aisearch_ai_modal_title', function($text) {
    return 'Oracle Pythia';
});

// Customize AI textarea placeholder
add_filter('geweb_aisearch_ai_textarea_placeholder', function($text) {
    return 'Write your detailed question to Pythia';
});
`

Available filters:
* `geweb_aisearch_search_placeholder` - Main search input placeholder
* `geweb_aisearch_ask_ai_button_text` - "Ask AI" button label
* `geweb_aisearch_ai_modal_title` - AI chat modal header
* `geweb_aisearch_ai_textarea_placeholder` - AI question textarea placeholder

== Changelog ==

= 2.2.0 =
* Migrated AI chat to the stable Interactions API with store=false
* Preserved thought and File Search signatures across follow-up questions
* Added response validation, safe source links, and retry support without losing completed conversation history
* Fixed HTML event handlers firing during answer cleanup and scroll locking after Escape
* Removed Gemini 2.5 Flash and Pro from the built-in list while preserving saved selections
* Changed the default for new installations to Gemini 3.5 Flash-Lite
* Preserved existing stores and documents; no re-indexing required
* Excluded password-protected posts from search and new indexing, and handled pending File Search uploads
* Corrected the minimum PHP version to 7.4 and checked required PHP extensions on activation

= 2.1.5 =
* Added new models
* Updated Gemini API request

= 2.1.4 =
* Fixed: Nonce compatibility with page caching plugins

= 2.1.3 =
* Improved: Modal overlay background opacity
* Added: Filters for customizing interface text labels
* Updated: Model gemini-3-pro-preview → gemini-3.1-pro-preview

= 2.1.2 =
* Improved: AI response display and formatting

= 2.1.1 =
* Fixed: Changed method visibility from private to public for better extensibility

= 2.1.0 =
* Added: AI Indexed status column in post list for enabled post types
* Added: Re-upload button to manually re-index individual posts

= 2.0.0 =
* Complete rewrite with modern architecture
* Added PSR-4 namespace support (Geweb\AISearch)
* Replaced cURL calls with WordPress HTTP API (wp_remote_request)
* Added support for Gemini 3 models with structured JSON responses
* API key is now encrypted with libsodium before storage
* Improved document sync: auto-upload on save, auto-delete on unpublish/delete
* Bulk library generation with pagination and live progress indicator
* Conversation history support in AI chat modal
* Source attribution with links to indexed pages
* Improved error handling and logging

= 1.0.0 =
* Initial release

== Upgrade Notice ==

= 2.2.0 =
AI chat now uses Interactions API and needs PHP 7.4+. Saved models and indexed documents are preserved. If an earlier release indexed password-protected content, remove those documents from File Search. Reload open chat pages after upgrading.

= 2.0.0 =
Major rewrite. After upgrading, please go to Settings → Geweb AI Search and click "Generate Library" to re-index your content. Your API key and settings will be preserved.

== Third-Party Libraries ==

This plugin bundles the following open-source library:

**league/html-to-markdown**
* Version: 5.x
* Author: The League of Extraordinary Packages
* License: MIT License
* Repository: https://github.com/thephpleague/html-to-markdown
* Purpose: Converts WordPress post HTML content to Markdown for AI indexing

== Support ==

* GitHub: https://github.com/mygeweb/geweb-ai-search
