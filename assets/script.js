jQuery(document).ready(function($) {

	const GewebModal = {
	    el: document.getElementById('geweb-search-modal'),
	    ai: document.getElementById('geweb-ai-modal'),

	    init() {
	        if (!this.el || !this.ai) return;
	        this.bindTriggers();
	        this.bindClose();
	        this.bindAIButton();
	    },

	    bindAIButton() {
	        $('.ask-ai').on('click', () => {
	            const query = $('#geweb-search-text').val().trim();
	            this.openAI(query);
	            GewebAIChat.sendMessage();
	        });
	    },

	    openAI(query) {
			this.el.close();
		    $('#geweb-ai-query-display').val(query);
		    GewebAIChat.toggleSubmitButton();
		    document.body.classList.add('no-scroll');
		    this.ai.showModal();
	    },

	    bindTriggers() {
	        const searchInputs = $('input[name="s"]');
	        const searchForms = searchInputs.closest('form');
	        const searchButtons = searchForms.find('button[type="submit"], button:not([type])');

	        searchInputs.on('click', (e) => {
	            e.preventDefault();
	            this.open();
	        });

			searchInputs.on('input', (e) => {
				if (!this.el.open) {
					this.open();
					$('#geweb-search-text').val($(e.target).val()).focus();
				}
			});

	        searchButtons.on('click', (e) => {
	            e.preventDefault();
	            this.open();
	        });

	        searchForms.on('submit', (e) => {
	            e.preventDefault();
	            this.open();
	        });
	    },

        bindClose() {
            const unlockScroll = () => {
                if (!this.el.open && !this.ai.open) {
                    document.body.classList.remove('no-scroll');
                }
            };
            $(this.el).on('close', unlockScroll);
            $(this.ai).on('close', unlockScroll);

            $('.close', this.el).on('click', () => {
                this.el.close();
                unlockScroll();
            });

            $(this.el).on('click', (e) => {
                if (e.target === this.el) {
                    this.el.close();
                    unlockScroll();
                }
            });

            $('.close', this.ai).on('click', () => {
                this.ai.close();
                unlockScroll();
            });

            $(this.ai).on('click', (e) => {
                if (e.target === this.ai) {
                    this.ai.close();
                    unlockScroll();
                }
            });
        },

	    open() {
            document.body.classList.add('no-scroll');
	        this.el.showModal();
	    }
	};

    const GewebAutocomplete = {
        timeout: null,
		$field: $('#geweb-search-text'),
	    $results: $('#geweb-autocomplete-results'),
	    $aiButton: $('.ask-ai'),

        init() {
            if (!this.$field.length) return;

            this.$field.on('input', () => this.handleInput());
        },

        handleInput() {
            clearTimeout(this.timeout);

            const query = this.$field.val().trim();

			this.toggleAIButton(query.length >= 3);

            if (query === '') {
                this.clearResults();
                return;
            }

            this.timeout = setTimeout(() => this.search(query), 300);
        },

		toggleAIButton(enabled) {
	        this.$aiButton.prop('disabled', !enabled || !geweb_aisearch.search_nonce);
	    },

        search(query) {
            $.ajax({
                url: geweb_aisearch.ajax_url,
                type: 'POST',
                data: {
                    action: 'geweb_search',
                    nonce: geweb_aisearch.search_nonce,
                    query: query
                },
                beforeSend: () => this.showLoading(),
                success: (response) => this.handleSuccess(response),
                error: () => this.showError()
            });
        },

        handleSuccess(response) {
            if (response.success && response.data.length > 0) {
                this.renderResults(response.data);
            } else {
                this.showNoResults();
            }
        },

        renderResults(items) {
            const $list = $('<ul></ul>');
            items.forEach(item => {
                if (!item || !GewebAIChat.isSafeUrl(item.url) || typeof item.title !== 'string') return;
                $list.append($('<li></li>').append($('<a></a>').attr('href', item.url).text(item.title)));
            });
            this.$results.empty().append($('<small>Results:</small>'), $list);
        },

        showLoading() {
            this.$results.html('<small>Searching...</small>');
        },

        showNoResults() {
            this.$results.html('<small>No results found</small>');
        },

        showError() {
            this.$results.html('<small>Error loading results</small>');
        },

        clearResults() {
            this.$results.html('');
        }
    };

	const GewebAIChat = {
	    $textarea: $('#geweb-ai-query-display'),
	    $submitBtn: $('#geweb-ask-ai-submit'),
	    $answerBox: $('.answer-box'),
	    // Opaque JSON steps are kept separately from the rendered conversation.
	    history: '[]',
	    isSending: false,
	    request: null,
	    requestVersion: 0,

	    init() {
	        if (!this.$textarea.length) return;

	        this.$textarea.on('input', () => this.toggleSubmitButton());
	        this.$submitBtn.on('click', () => this.sendMessage());
	        this.$textarea.on('keydown', (e) => {
	            if (e.key === 'Enter' && !e.shiftKey) {
	                e.preventDefault();
	                if (!this.$submitBtn.prop('disabled')) {
	                    this.sendMessage();
	                }
	            }
	        });
	    },

	    toggleSubmitButton() {
	        const hasText = this.$textarea.val().trim().length > 0;
	        this.$submitBtn.prop('disabled', this.isSending || !hasText);
	    },

	    sendMessage() {
	        const message = this.$textarea.val().trim();
	        if (!message || this.isSending) return;

	        this.appendMessage(message, 'user');

	        this.isSending = true;
	        const requestVersion = ++this.requestVersion;
	        this.$textarea.val('');
	        this.toggleSubmitButton();

	        const $loader = $('<p class="ai-message loading"></p>').text(geweb_aisearch.chat_thinking || 'Thinking...');
	        this.$answerBox.append($loader);
	        this.scrollToBottom();

	        this.request = $.ajax({
	            url: geweb_aisearch.ajax_url,
	            type: 'POST',
	            dataType: 'json',
	            data: {
	                action: 'geweb_ai_chat',
	                nonce: geweb_aisearch.search_nonce,
	                messages: [{ role: 'user', content: message }],
	                history: this.history
	            },
	            success: (response) => {
	                if (requestVersion === this.requestVersion) {
	                    this.handleResponse(response, $loader, message);
	                }
	            },
	            error: () => {
	                if (requestVersion === this.requestVersion) {
	                    this.handleError($loader, message, geweb_aisearch.chat_connection_error || 'Connection error. Please try again.');
	                }
	            },
	            complete: () => {
	                if (requestVersion === this.requestVersion) {
	                    this.request = null;
	                    this.isSending = false;
	                    this.toggleSubmitButton();
	                }
	            }
	        });
	    },

		handleResponse(response, $loader, message) {
		    if (!response || response.success !== true) {
		        const error = response && response.data && typeof response.data.message === 'string'
		            ? response.data.message : (geweb_aisearch.chat_error || 'Unable to get a response. Please try again.');
		        this.handleError($loader, message, error);
		        return;
		    }

		    const data = response.data;
		    try {
		        if (!data || typeof data.answer !== 'string' || !data.answer.trim() || typeof data.history !== 'string') {
		            throw new Error('Invalid chat response');
		        }
		        const steps = JSON.parse(data.history);
		        if (!Array.isArray(steps) || steps.length < 2 || !steps[steps.length - 1] ||
		            steps[steps.length - 1].type !== 'model_output') {
		            throw new Error('Invalid chat history');
		        }
		    } catch (error) {
		        this.handleError($loader, message, geweb_aisearch.chat_invalid_response || 'Invalid response from AI. Reload this page and try again.');
		        return;
		    }

		    $loader.remove();
		    this.appendMessage(data, 'ai');
		    this.history = data.history;
		},

		handleError($loader, message, error) {
		    $loader.remove();
		    if (!this.$textarea.val().trim()) {
		        this.$textarea.val(message);
		    }
		    this.$answerBox.append($('<p class="ai-message"></p>').text(error));
		    this.scrollToBottom();
		},

		appendMessage(text, type) {
		    if (type === 'user') {
		        const $msg = $(`<p class="user-message">${this.escapeHtml(text)}</p>`);
		        this.$answerBox.append($msg);
		    } else {
		        const $container = $('<div class="ai-message"></div>');
						$container.html(this.sanitizeAnswer(text.answer));

		        if (Array.isArray(text.sources) && text.sources.length > 0) {
		            const $sourcesList = $('<ul></ul>');
		            text.sources.forEach(source => {
		                if (!source || typeof source.title !== 'string' || !this.isSafeUrl(source.url)) return;
		                const $link = $('<a></a>').attr({
		                    href: source.url,
		                    target: '_blank',
		                    rel: 'noopener noreferrer'
		                }).text(source.title);
		                $sourcesList.append($('<li></li>').append($link));
		            });
		            $container.append($sourcesList);
		        }

		        this.$answerBox.append($container);
		    }

		    this.scrollToBottom();
		},

	    scrollToBottom() {
	        this.$answerBox[0].scrollTop = this.$answerBox[0].scrollHeight;
	    },

	    escapeHtml(text) {
	        const div = document.createElement('div');
	        div.textContent = text;
	        return div.innerHTML;
	    },

	    isSafeUrl(url) {
	        if (typeof url !== 'string') return false;
	        try {
	            const parsed = new URL(url);
	            return parsed.protocol === 'http:' || parsed.protocol === 'https:';
	        } catch (error) {
	            return false;
	        }
	    },

			sanitizeAnswer(html) {
					// Wrap bare URLs in anchor tags
					const urlRegex = /(?<!href=["'])(?<!src=["'])(https?:\/\/[^\s<>"']+)/g;
					html = html.replace(urlRegex, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>');

					// Allow safe tags only
					const allowed = ['p', 'br', 'b', 'strong', 'i', 'em', 'ul', 'ol', 'li', 'a', 'h1', 'h2', 'h3'];
					// Template content is inert: images cannot fire handlers while being cleaned.
					const template = document.createElement('template');
					template.innerHTML = html;

					template.content.querySelectorAll('*').forEach(el => {
							if (!allowed.includes(el.tagName.toLowerCase())) {
									el.replaceWith(document.createTextNode(el.textContent));
									return;
							}
							Array.from(el.attributes).forEach(attr => {
									if (el.tagName.toLowerCase() === 'a' && attr.name === 'href') {
											if (!this.isSafeUrl(attr.value)) {
													el.removeAttribute('href');
											}
									} else if (!['target', 'rel'].includes(attr.name)) {
											el.removeAttribute(attr.name);
									}
							});
							if (el.tagName.toLowerCase() === 'a') {
									el.setAttribute('target', '_blank');
									el.setAttribute('rel', 'noopener noreferrer');
							}
					});

					return template.innerHTML;
			},

	    reset() {
	        ++this.requestVersion;
	        if (this.request) this.request.abort();
	        this.request = null;
	        this.isSending = false;
	        this.history = '[]';
	        this.$answerBox.html('');
	        this.$textarea.val('');
	        this.toggleSubmitButton();
	    }
	};

	GewebModal.init();
	GewebAutocomplete.init();
	GewebAIChat.init();

    $.post(geweb_aisearch.ajax_url, { action: 'geweb_get_nonce' }, function(response) {
        if (response.success) {
            geweb_aisearch.search_nonce = response.data.nonce;
            GewebAutocomplete.toggleAIButton((GewebAutocomplete.$field.val() || '').trim().length >= 3);
        }
    });
});
