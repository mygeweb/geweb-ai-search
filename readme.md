# Geweb AI Search

**AI-powered search for WordPress using Google Gemini. Smart answers, source links, and instant autocomplete — all in one modal.**

![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-blue?logo=wordpress)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777BB4?logo=php)
![License](https://img.shields.io/badge/License-GPLv2-green)
![Version](https://img.shields.io/badge/Version-2.2.0-orange)

---

Geweb AI Search transforms your WordPress search into an intelligent assistant powered by Google Gemini AI. Instead of returning a plain list of matching posts, it understands the user's question and provides a direct, contextual answer — along with links to the source pages.

The plugin intercepts the standard WordPress search form and opens a modal with two modes: instant autocomplete suggestions (via WP_Query) and a full AI chat powered by Google Gemini File Search.

**[Official WordPress Plugin Page](https://wordpress.org/plugins/geweb-ai-search/)**  
**[Live Demo](https://aisearch.mygeweb.com/)**

## Features

- **AI-Powered Answers** — Uses Google Gemini File Search to find relevant content and generate natural-language answers
- **Conversation History** — Users can ask follow-up questions; the context is maintained across the session
- **Source Attribution** — Every AI answer includes links to the pages it was based on
- **Instant Autocomplete** — Traditional keyword search with live suggestions while typing
- **Automatic Indexing** — Posts are automatically uploaded to Gemini when published or updated
- **Bulk Library Generation** — Index all existing content with one click and a live progress indicator
- **Multiple AI Models** — Choose from Gemini 3 models, with Gemini 3.5 Flash-Lite as the default
- **Multiple Post Types** — Index any public post type: posts, pages, or custom post types
- **Secure API Key Storage** — API key is encrypted with libsodium before being stored in the database

## How It Works

1. The plugin converts your WordPress posts to Markdown format (with URL and title in frontmatter)
2. Each document is uploaded to a Google Gemini File Search Store
3. When a user submits a search query, the Gemini Interactions API searches the indexed documents and generates an answer
4. The answer is displayed in a chat modal along with source links

Conversation steps, including thought and File Search signatures, are kept in browser memory and resent with follow-up questions. Requests use `store=false`; the plugin does not save Interaction objects for later retrieval. Closing the dialog preserves the conversation; reloading the page clears it.

## Requirements

- PHP 7.4 or higher with DOM and XML. WordPress provides a fallback for the Sodium extension.
- WordPress 6.0 or higher
- Google Gemini API key — free at [aistudio.google.com](https://aistudio.google.com/app/apikey)

## Installation

### From WordPress.org

1. Go to **Plugins → Add New**
2. Search for "Geweb AI Search"
3. Click **Install Now**, then **Activate**

### Manual

1. Download the ZIP from the [Official WordPress Plugin Page](https://wordpress.org/plugins/geweb-ai-search/)
2. Go to **Plugins → Add New → Upload Plugin**
3. Select the ZIP and click **Install Now**
4. Activate the plugin

## Configuration

1. Go to **Settings → Geweb AI Search**
2. Enter your Google Gemini API key
3. Select the AI model (recommended: `gemini-3.5-flash-lite`)
4. Choose which post types to index
5. Click **Save Settings** — a Gemini File Search Store will be created automatically
6. Click **Generate Library** to index all existing published content

Upgrading to 2.2.0 preserves your existing model selection, File Search Store, and indexed documents; re-indexing is not required. Gemini 2.5 Flash and Pro are removed from the built-in model list. If either is already selected, it remains in use until you explicitly choose another model. Google will redirect their requests from December 1, 2026; see [model deprecations](https://aistudio.google.com/docs/deprecations). Reload any already-open chat pages after upgrading.

## Customization

### Modify AI Behavior
```php
// Customize AI system instruction
add_filter('geweb_aisearch_gemini_system_instruction', function($instruction) {
    return $instruction . "\nAlways respond in a friendly, conversational tone.";
});

// Limit available models in settings
add_filter('geweb_aisearch_gemini_models', function($models) {
    return ['gemini-3.5-flash-lite', 'gemini-3.8-flash'];
});
```

### Translate Interface Texts
```php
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
```

### Available Filters

**AI Behavior:**
- `geweb_aisearch_gemini_system_instruction` - Modify AI prompt/behavior
- `geweb_aisearch_gemini_models` - Customize available model list in settings

**Interface Texts:**
- `geweb_aisearch_search_placeholder` - Main search input placeholder
- `geweb_aisearch_ask_ai_button_text` - "Ask AI" button label
- `geweb_aisearch_ai_modal_title` - AI chat modal header
- `geweb_aisearch_ai_textarea_placeholder` - AI question textarea placeholder

### AI Chat AJAX Contract

The `geweb_ai_chat` action keeps the existing search nonce. Send `messages` containing one `{role: 'user', content: '...'}` object and `history` as a JSON string (initially `[]`). Successful responses retain `answer` and `sources` and add `history`, a JSON string for the next request. Keep this technical history opaque and separate from rendered HTML.

Single-turn requests without `history` remain accepted. Older multi-turn text histories require a page reload because they do not contain the model and File Search signatures needed by the new API.

## Third-Party Services

This plugin connects to the **Google Gemini API** to index your content and answer user queries.

- Chat endpoint: `POST https://generativelanguage.googleapis.com/v1/interactions`
- Indexing endpoints: `https://generativelanguage.googleapis.com/v1beta/` and `https://generativelanguage.googleapis.com/upload/v1beta/`
- [Terms of Service](https://ai.google.dev/gemini-api/terms)
- [Privacy Policy](https://policies.google.com/privacy)

**Data sent to Google:**
- Your post content (title and body), converted to Markdown, is uploaded to Gemini for indexing
- User questions and previous conversation steps (including model outputs and tool signatures) are sent to Gemini to generate answers

Chat requests use `store=false` without `previous_interaction_id`. The plugin does not persist conversations in WordPress or browser storage. Google's handling of requests remains subject to its terms and privacy policy.

## Third-Party Libraries

This plugin bundles [league/html-to-markdown](https://github.com/thephpleague/html-to-markdown) (MIT License) — used to convert WordPress post HTML to Markdown for AI indexing.

## Changelog

### 2.2.0
- Migrated AI chat to the stable Interactions API with `store=false`
- Preserved thought and File Search signatures across follow-up questions
- Added response validation, safe source links, and retry support without losing completed conversation history
- Fixed HTML event handlers firing during answer cleanup and scroll locking after Escape
- Removed Gemini 2.5 Flash and Pro from the built-in list while preserving saved selections
- Changed the default for new installations to Gemini 3.5 Flash-Lite
- Preserved existing stores and documents; no re-indexing required
- Excluded password-protected posts from search and new indexing, and handled pending File Search uploads
- Corrected the minimum PHP version to 7.4 and checked required PHP extensions on activation

### 2.1.5
- Added new models
- Updated Gemini API request

### 2.1.4
- Fixed nonce compatibility with page caching plugins

### 2.1.3
- Improved: Modal overlay background opacity
- Added: Filters for customizing interface text labels
- Updated: Model gemini-3-pro-preview → gemini-3.1-pro-preview

### 2.1.2
- Improved: AI response display and formatting

### 2.1.1
- Fixed: Changed method visibility from private to public for better extensibility

### 2.1.0
- Added: AI Indexed status column in post list for enabled post types
- Added: Re-upload button to manually re-index individual posts

### 2.0.0
- Complete rewrite with modern architecture
- PSR-4 namespace support
- WordPress HTTP API instead of cURL
- Gemini 3 models support with structured JSON responses
- API key encryption with libsodium
- Auto document sync on save/delete
- Conversation history support

## License

GPLv2 or later — see [LICENSE](LICENSE)
