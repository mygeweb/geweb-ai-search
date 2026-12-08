<?php
namespace Geweb\AISearch;

defined('ABSPATH') || exit;

/**
 * Gemini AI Provider
 *
 * Handles all interactions with Google Gemini API
 */
class Gemini {
    /**
     * API endpoints
     */
    private const API_BASE = 'https://generativelanguage.googleapis.com/v1beta';
    private const API_UPLOAD_BASE = 'https://generativelanguage.googleapis.com/upload/v1beta';
    private const INTERACTIONS_URL = 'https://generativelanguage.googleapis.com/v1/interactions';

    /**
     * Option key for storing File Search Store data
     */
    private const OPTION_STORE = 'geweb_aisearch_gemini_store';

    /**
     * Option key for Model
     */
    private const OPTION_MODEL = 'geweb_aisearch_model';

    /**
     * Default system instruction
     */
    private const DEFAULT_SYSTEM_INSTRUCTION = "You are a knowledge base search assistant.\n\n" .
        "Your task:\n" .
        "1. Summarize the information from the documents in your own words. Avoid direct long quotes.\n" .
        "2. Provide a clear answer to the user's question\n" .
        "3. Extract the URL from the frontmatter of each document used (line 'url: ...')\n" .
        "4. Return a list of sources with URLs and page titles\n\n" .
        "Rules:\n" .
        "- Answer briefly in your own words based on the provided data\n" .
        "- Use only information from the found documents\n" .
        "- If there's no information — say so\n" .
        "- Add to sources only the pages you actually used for the answer\n" .
        "- Do not use markdown in response, change it to html\n" .
        "- URL is taken from the document's frontmatter (---\\nurl: ...\\n---)\n" .
        "- Title is taken from H1 in the document\n\n";

    /**
     * @var string Gemini API key
     */
    private string $apiKey;

    /**
     * @var string Selected model name
     */
    private string $model;

    /**
     * Constructor
     *
     * @param string $apiKey Gemini API key
     * @param string $model Model name
     */
    public function __construct() {
        $encryption = new Encryption();

        $this->apiKey = $encryption->getApiKey();
        $this->model = $this->getModel();
    }

    /**
     * Create new File Search Store
     *
     * @param string $name Store display name
     */
    public function createStore(string $name = 'WebsiteSearch'): bool {
        $url = self::API_BASE . '/fileSearchStores';
        $body = ['display_name' => $name . '-' . time()];

        try {
            $result = $this->makeRequest($url, $body, 'POST');
            if (!empty($result['name']) && update_option(self::OPTION_STORE, $result['name'])) {
                return true;
            }
        } catch (\Exception $e) {}
        return false;
    }

    /**
     * Get File Search Store data
     *
     * @return string Store name or empty string if not exists
     */
    public function getStoreData(): string {
        return get_option(self::OPTION_STORE, '');
    }

    /**
     * Upload document to Gemini File Search Store
     *
     * @param string $content Markdown document content
     * @param int $postId WordPress post ID
     * @return string Document name in Gemini system
     * @throws \Exception On upload error
     */
    public function uploadDocument(string $content, int $postId): string {
        $storeName = $this->getStoreData();
        if (empty($this->apiKey) || empty($storeName)) {
            throw new \Exception('Configuration error');
        }

        $url = self::API_UPLOAD_BASE . '/' . $storeName . ':uploadToFileSearchStore';

        $boundary = uniqid();
        $metadata = wp_json_encode([
            'displayName' => "{$postId}.md",
            'mimeType'    => 'text/markdown',
        ]);

        $body  = "--{$boundary}\r\n";
        $body .= "Content-Type: application/json; charset=UTF-8\r\n\r\n";
        $body .= $metadata . "\r\n";
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/markdown\r\n\r\n";
        $body .= $content . "\r\n";
        $body .= "--{$boundary}--";

        $response = wp_remote_post($url, [
            'timeout' => 120,
            'headers' => [
                'Content-Type'           => "multipart/related; boundary={$boundary}",
                'X-Goog-Upload-Protocol' => 'multipart',
                'x-goog-api-key'         => $this->apiKey,
            ],
            'body' => $body,
        ]);

        if (is_wp_error($response)) {
            throw new \Exception('Upload request failed.');
        }

        $httpCode     = wp_remote_retrieve_response_code($response);
        $responseBody = wp_remote_retrieve_body($response);

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new \Exception(esc_html("Upload failed with HTTP code {$httpCode}"));
        }

        $result = json_decode($responseBody, true);
        // Poll the operation returned by Google, with a bounded wait per document.
        if (is_array($result) && empty($result['done']) && empty($result['response']) && empty($result['error'])) {
            $operation = $result['name'] ?? '';
            if (!is_string($operation) ||
                !preg_match('~^' . preg_quote($storeName, '~') . '/(?:upload/)?operations/[a-zA-Z0-9_-]+$~D', $operation)) {
                throw new \Exception('Invalid upload operation.');
            }
            for ($attempt = 0; $attempt < 4 && empty($result['done']) && empty($result['error']); $attempt++) {
                sleep(1);
                $result = $this->makeRequest(self::API_BASE . '/' . $operation, [], 'GET', 3);
            }
            if (empty($result['done']) && empty($result['error'])) {
                throw new \Exception('File Search upload is still pending.');
            }
        }
        $documentName = ((array) ($result['response'] ?? []))['documentName'] ?? '';
        if (!empty($result['error']) || !is_string($documentName) || $documentName === '') {
            throw new \Exception('Invalid upload response');
        }

        return $documentName;
    }

    /**
     * Delete document from Gemini File Search Store
     *
     * @param string $documentName Full document name in Gemini system
     * @return void
     * @throws \Exception On deletion error
     */
    public function deleteDocument(string $documentName): void {
        if (empty($this->apiKey)) {
            throw new \Exception('Configuration error');
        }

        $url = self::API_BASE . '/' . $documentName . '?force=1';

        $response = wp_remote_request($url, [
            'method'  => 'DELETE',
            'timeout' => 30,
            'headers' => [
                'Content-Type' => 'application/json',
                'x-goog-api-key' => $this->apiKey,
            ],
        ]);

        if (is_wp_error($response)) {
            throw new \Exception('Document deletion request failed.');
        }
        $status = wp_remote_retrieve_response_code($response);
        if ($status !== 404 && ($status < 200 || $status >= 300)) {
            throw new \Exception(esc_html("Document deletion failed with HTTP code {$status}"));
        }
    }

    /**
     * Search in documents using Gemini File Search
     *
     * @param array $messages The current user message, in the existing messages format
     * @param string $history JSON-encoded steps from previously completed turns
     * @return array Display answer, optional sources, and JSON-encoded technical history
     * @throws \Exception On API or network error
     */
    public function search(array $messages, string $history = '[]'): array {
        $storeName = $this->getStoreData();
        if (empty($this->apiKey) || empty($storeName)) {
            throw new \Exception('Configuration error');
        }

        if (count($messages) !== 1) {
            throw new \Exception('Please reload this page to start a new conversation.');
        }

        $message = reset($messages);
        if (!is_array($message) || ($message['role'] ?? '') !== 'user' ||
            !isset($message['content']) || !is_string($message['content']) || trim($message['content']) === '') {
            throw new \Exception('A non-empty user message is required.');
        }

        // Decode to objects so empty objects and opaque tool metadata survive round trips.
        $steps = json_decode($history);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($steps)) {
            throw new \Exception('Invalid chat history. Reload this page to start a new conversation.');
        }
        $this->validateHistory($steps);
        $steps[] = (object) [
            'type' => 'user_input',
            'content' => [(object) ['type' => 'text', 'text' => $message['content']]],
        ];

        $body = $this->buildSearchBody($steps, $storeName);
        $result = $this->makeRequest(self::INTERACTIONS_URL, $body);
        if (($result['status'] ?? '') !== 'completed' || !empty($result['errors']) ||
            !isset($result['steps']) || !is_array($result['steps']) || empty($result['steps'])) {
            throw new \Exception('The AI response could not be completed. Please try again.');
        }

        $responseText = $this->getResponseText($result['steps']);
        $steps = array_merge($steps, $result['steps']);
        $this->validateHistory($steps);

        // Format only the display copy. The original output stays in the technical history.
        $answer = $responseText;
        $sources = [];
        if (!$this->isGemini2Model($this->model)) {
            $decoded = json_decode($responseText, true);
            if (is_array($decoded) && isset($decoded['answer']) && is_string($decoded['answer'])) {
                $answer = $decoded['answer'];
                $sources = $this->getSources($decoded['sources'] ?? []);
            }
        }
        if (trim($answer) === '') {
            throw new \Exception('Empty response from AI. Please try again.');
        }

        $encodedHistory = wp_json_encode($steps);
        if (!is_string($encodedHistory)) {
            throw new \Exception('Unable to preserve the conversation. Please try again.');
        }

        return [
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- This is the existing WordPress core content filter.
            'answer' => apply_filters('the_content', $answer),
            'sources' => $sources,
            'history' => $encodedHistory,
        ];
    }

    /**
     * Validate the text/File Search timeline without rewriting signed steps.
     */
    private function validateHistory(array $steps): void {
        $lastType = '';
        $pendingCalls = [];
        $seenCalls = [];
        foreach ($steps as $step) {
            $valid = is_object($step) && isset($step->type) && is_string($step->type);
            $type = $valid ? $step->type : '';
            if ($type === 'user_input' || $type === 'model_output') {
                $valid = $valid && isset($step->content) && is_array($step->content) && !empty($step->content);
                if ($valid) {
                    foreach ($step->content as $content) {
                        if (!is_object($content) || ($content->type ?? '') !== 'text' ||
                            !isset($content->text) || !is_string($content->text)) {
                            $valid = false;
                            break;
                        }
                    }
                }
                if ($type === 'user_input') {
                    $valid = $valid && ($lastType === '' || $lastType === 'model_output');
                    $seenCalls = [];
                }
                $valid = $valid && empty($pendingCalls);
            } elseif ($type === 'thought') {
                $valid = $valid && isset($step->signature) && is_string($step->signature) && $step->signature !== '';
                $valid = $valid && (!property_exists($step, 'summary') || is_array($step->summary));
                if ($valid && isset($step->summary)) {
                    foreach ($step->summary as $content) {
                        if (!is_object($content) || !isset($content->type) ||
                            !in_array($content->type, ['text', 'image', 'audio', 'video', 'document'], true) ||
                            ($content->type === 'text' && (!isset($content->text) || !is_string($content->text)))) {
                            $valid = false;
                            break;
                        }
                    }
                }
            } elseif ($type === 'file_search_call') {
                $valid = $valid && isset($step->id) && is_string($step->id) && $step->id !== '';
                if ($valid) {
                    $valid = !isset($seenCalls[$step->id]);
                    $seenCalls[$step->id] = true;
                    $pendingCalls[$step->id] = true;
                }
            } elseif ($type === 'file_search_result') {
                $valid = $valid && isset($step->call_id) && is_string($step->call_id) && isset($pendingCalls[$step->call_id]);
                if ($valid) {
                    unset($pendingCalls[$step->call_id]);
                }
            } else {
                $valid = false;
            }
            if ($valid && property_exists($step, 'signature') && !is_string($step->signature)) {
                $valid = false;
            }
            if (!$valid || ($lastType === '' && $type !== 'user_input')) {
                throw new \Exception('Invalid chat history. Reload this page to start a new conversation.');
            }
            $lastType = $type;
        }
        if (!empty($steps) && ($lastType !== 'model_output' || !empty($pendingCalls))) {
            throw new \Exception('Invalid chat history. Reload this page to start a new conversation.');
        }
    }

    /**
     * Read only the final model output, excluding pre-tool text and thoughts.
     */
    private function getResponseText(array $steps): string {
        foreach (array_reverse($steps) as $step) {
            if (!is_object($step) || ($step->type ?? '') !== 'model_output') {
                continue;
            }
            if (!isset($step->content) || !is_array($step->content)) {
                break;
            }
            $text = '';
            foreach ($step->content as $content) {
                if (is_object($content) && ($content->type ?? '') === 'text' &&
                    isset($content->text) && is_string($content->text)) {
                    $text .= $content->text;
                }
            }
            if (trim($text) !== '') {
                return $text;
            }
            break;
        }
        throw new \Exception('Empty response from AI. Please try again.');
    }

    /**
     * Normalize untrusted source links for the display response only.
     */
    private function getSources($sources): array {
        $safeSources = [];
        if (!is_array($sources)) {
            return $safeSources;
        }
        foreach ($sources as $source) {
            if (!is_array($source) || !isset($source['url'], $source['title']) ||
                !is_string($source['url']) || !is_string($source['title']) ||
                !preg_match('~^https?://~i', $source['url'])) {
                continue;
            }
            $url = esc_url_raw($source['url'], ['http', 'https']);
            if ($url !== '') {
                $safeSources[] = ['url' => $url, 'title' => sanitize_text_field($source['title'])];
            }
        }
        return $safeSources;
    }

    /**
     * Make HTTP request to Gemini API
     *
     * @param string $url Full API URL
     * @param array $body Request body
     * @param string $method HTTP method
     * @param int $timeout Request timeout in seconds
     * @return array Decoded JSON response
     * @throws \Exception On request error
     */
    private function makeRequest(string $url, array $body, string $method = 'POST', int $timeout = 120): array {
        if (empty($this->apiKey)) {
            throw new \Exception('Configuration error');
        }

        $encodedBody = wp_json_encode($body);
        if (!is_string($encodedBody)) {
            throw new \Exception('Unable to encode the AI request. Please try again.');
        }

        $args = [
            'method'  => $method,
            'timeout' => $timeout,
            'headers' => [
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
                'x-goog-api-key' => $this->apiKey,
            ],
        ];
        if ($method !== 'GET') {
            $args['body'] = $encodedBody;
        }
        $response = wp_remote_request($url, $args);

        if (is_wp_error($response)) {
            throw new \Exception(esc_html('API request failed: ' . $response->get_error_message()));
        }

        $httpCode = wp_remote_retrieve_response_code($response);
        $responseBody = wp_remote_retrieve_body($response);

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new \Exception(esc_html("API request failed with HTTP code {$httpCode}"));
        }

        $result = json_decode($responseBody);
        if (json_last_error() !== JSON_ERROR_NONE || !is_object($result)) {
            throw new \Exception('Invalid response from AI. Please try again.');
        }

        return (array) $result;
    }

    /**
     * Build request body for search API call
     *
     * @param array $steps Conversation steps ending with the current user input
     * @param string $storeName File Search Store name
     * @return array Request body
     */
    private function buildSearchBody(array $steps, string $storeName): array {
        // Get system instruction with filter support
        $systemInstruction = apply_filters(
            'geweb_aisearch_gemini_system_instruction',
            self::DEFAULT_SYSTEM_INSTRUCTION
        );

        // Base request body
        $body = [
            'model' => $this->model,
            'system_instruction' => $systemInstruction,
            'input' => $steps,
            'store' => false,
            'stream' => false,
            'background' => false,
            'generation_config' => ['thinking_level' => 'medium'],
            'tools' => [[
                'type' => 'file_search',
                'file_search_store_names' => [$storeName],
            ]],
        ];

        // Add JSON schema for Gemini 3+ models
        if (!$this->isGemini2Model($this->model)) {
            $body['response_format'] = [
                'type' => 'text',
                'mime_type' => 'application/json',
                'schema' => [
                    'type' => 'object',
                    'properties' => [
                        'answer' => [
                            'type' => 'string',
                            'description' => 'Answer to the user question in HTML format do not use markdown'
                        ],
                        'sources' => [
                            'type' => 'array',
                            'description' => 'List of sources used for the answer',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'url' => [
                                        'type' => 'string',
                                        'description' => 'Page URL'
                                    ],
                                    'title' => [
                                        'type' => 'string',
                                        'description' => 'Page title'
                                    ]
                                ],
                                'required' => ['url', 'title']
                            ]
                        ]
                    ],
                    'required' => ['answer', 'sources']
                ]
            ];
        }

        return $body;
    }

    /**
	 * https://aistudio.google.com/docs/file-search#supported-models
     * Get list of available Gemini models
     *
     * @return array Model names
     */
    public function getModels(): array {
        $models = [
            'gemini-3.5-flash-lite',
            'gemini-3.6-flash',
            'gemini-3.8-flash',
        ];
        return apply_filters('geweb_aisearch_gemini_models', $models);
    }

    /**
     * Get Selected Model
     *
     * @return string Model
     */
    public function getModel(): string {
        $models = $this->getModels();
        return get_option(self::OPTION_MODEL, reset($models) ?: 'gemini-3.5-flash-lite');
    }

    /**
     * Check if the saved model needs text-only output when using File Search
     *
     * @param string $model Model name
     * @return bool True if Gemini 2.x model
     */
    private function isGemini2Model(string $model): bool {
        return strpos($model, 'gemini-2') === 0;
    }
}
