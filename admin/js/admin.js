function initGeneralSettings(element, data) {
  const timezone = element.querySelector('#timezone');
  const server_time = element.querySelector('#server_time');
  const local_time = element.querySelector('#local_time');
  let intervalId = 0;

  const updateTimes = () => {
    // Update local time with selected timezone
    if (local_time && timezone?.value) {
      const options = {
        timeZone: timezone.value,
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false
      };
      local_time.textContent = new Date().toLocaleString('en-GB', options).replace(',', '');
    }

    // Update server time (add elapsed time to initial server time)
    if (server_time) {
      // Parse d/m/Y H:i:s format
      const parts = server_time.textContent.match(/(\d+)\/(\d+)\/(\d+)\s+(\d+):(\d+):(\d+)/);
      if (parts) {
        const seconds = parseInt(parts[6]) + 1;
        const serverStartTime = new Date(parts[3], parts[2] - 1, parts[1], parts[4], parts[5], seconds);
        const currentServerTime = new Date(serverStartTime.getTime());
        server_time.textContent = Utils.date.format(currentServerTime, 'DD/MM/YYYY HH:mm:ss', 'th-CE');
      }

    }
  };

  if (timezone && server_time && local_time) {
    updateTimes();
    intervalId = window.setInterval(updateTimes, 1000);
  }

  // Return cleanup function (optional)
  return () => {
    window.clearInterval(intervalId);
  };
}

function initEmailSettings(element, data) {
  const email_SMTPAuth = element.querySelector('#email_SMTPAuth');
  const test_email = element.querySelector('#test_email');

  // Security (STARTTLS/SSL) ไม่ขึ้นกับการเข้าสู่ระบบ — mail server ที่ไม่ต้อง login ก็บังคับ STARTTLS ได้
  const smtpAuthChange = () => {
    element.querySelector('#email_Username').disabled = !email_SMTPAuth.checked;
    element.querySelector('#email_Password').disabled = !email_SMTPAuth.checked;
  };
  email_SMTPAuth.addEventListener('change', smtpAuthChange);
  smtpAuthChange();

  // Test email button handler - sends to logged-in user's email
  const testEmailClick = async () => {
    // Disable button during request
    test_email.disabled = true;
    const originalText = test_email.innerHTML;
    test_email.innerHTML = '<span class="spinner"></span> ' + Now.translate('Sending...');

    try {
      const response = await ApiService.post('../api/index/settings/testEmail');

      if (response.success) {
        NotificationManager.success(response.message || Now.translate('Test sent successfully'));
      } else {
        NotificationManager.error(response.message || Now.translate('Failed to send test'));
      }
    } catch (error) {
      NotificationManager.error(Now.translate('Failed to send test'));
    } finally {
      test_email.disabled = false;
      test_email.innerHTML = originalText;
    }
  };

  if (test_email) {
    test_email.addEventListener('click', testEmailClick);
  }

  // Return cleanup function
  return () => {
    email_SMTPAuth.removeEventListener('change', smtpAuthChange);
    if (test_email) {
      test_email.removeEventListener('click', testEmailClick);
    }
  };
}

function initTelegramSettings(element, data) {
  const telegram_bot_token = element.querySelector('#telegram_bot_token');
  const telegram_chat_id = element.querySelector('#telegram_chat_id');
  const telegram_webhook_url = element.querySelector('#telegram_webhook_url');
  const telegram_webhook_secret = element.querySelector('#telegram_webhook_secret');
  const generate_telegram_webhook_secret = element.querySelector('#generate_telegram_webhook_secret');
  const test_telegram = element.querySelector('#test_telegram');
  const set_telegram_webhook = element.querySelector('#set_telegram_webhook');
  const delete_telegram_webhook = element.querySelector('#delete_telegram_webhook');

  const setBusy = (button, text) => {
    if (!button) {
      return () => {};
    }
    button.disabled = true;
    const originalText = button.innerHTML;
    button.innerHTML = '<span class="spinner"></span> ' + text;

    return () => {
      button.disabled = false;
      button.innerHTML = originalText;
    };
  };

  const generateSecretToken = (length = 40) => {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
    const size = Math.max(16, length);
    const buffer = new Uint8Array(size);

    if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
      window.crypto.getRandomValues(buffer);
    } else {
      for (let i = 0; i < size; i += 1) {
        buffer[i] = Math.floor(Math.random() * 256);
      }
    }

    let token = '';
    for (let i = 0; i < size; i += 1) {
      token += alphabet.charAt(buffer[i] % alphabet.length);
    }

    return token;
  };

  const testTelegramClick = async () => {
    if (!telegram_bot_token.value || !telegram_chat_id.value) {
      NotificationManager.error(Now.translate('Please fill in') + ' Bot token ' + Now.translate('and') + ' Chat ID');
      return;
    }

    const restoreButton = setBusy(test_telegram, Now.translate('Sending...'));

    try {
      const response = await ApiService.post('../api/index/settings/testTelegram', {
        bot_token: telegram_bot_token.value,
        chat_id: telegram_chat_id.value
      });

      if (response.success) {
        NotificationManager.success(response.message || Now.translate('Test sent successfully'));
      } else {
        NotificationManager.error(response.message || Now.translate('Failed to send test'));
      }
    } catch (error) {
      NotificationManager.error(Now.translate('Failed to send test'));
    } finally {
      restoreButton();
    }
  };

  const setTelegramWebhookClick = async () => {
    if (!telegram_bot_token.value || !telegram_webhook_url.value) {
      NotificationManager.error(Now.translate('Please fill in') + ' Bot token ' + Now.translate('and') + ' Webhook URL');
      return;
    }

    const restoreButton = setBusy(set_telegram_webhook, 'Setting...');

    try {
      const response = await ApiService.post('../api/index/settings/setTelegramWebhook', {
        bot_token: telegram_bot_token.value,
        webhook_url: telegram_webhook_url.value,
        secret_token: telegram_webhook_secret ? telegram_webhook_secret.value : ''
      });

      if (response.success) {
        NotificationManager.success(response.message || 'Telegram webhook configured');
      } else {
        NotificationManager.error(response.message || 'Failed to configure Telegram webhook');
      }
    } catch (error) {
      NotificationManager.error('Failed to configure Telegram webhook');
    } finally {
      restoreButton();
    }
  };

  const deleteTelegramWebhookClick = async () => {
    if (!telegram_bot_token.value) {
      NotificationManager.error(Now.translate('Please fill in') + ' Bot token');
      return;
    }

    const restoreButton = setBusy(delete_telegram_webhook, 'Removing...');

    try {
      const response = await ApiService.post('api/index/settings/deleteTelegramWebhook', {
        bot_token: telegram_bot_token.value
      });

      if (response.success) {
        NotificationManager.success(response.message || 'Telegram webhook removed');
      } else {
        NotificationManager.error(response.message || 'Failed to remove Telegram webhook');
      }
    } catch (error) {
      NotificationManager.error('Failed to remove Telegram webhook');
    } finally {
      restoreButton();
    }
  };

  const generateTelegramWebhookSecretClick = () => {
    if (!telegram_webhook_secret) {
      return;
    }

    telegram_webhook_secret.value = generateSecretToken();
    NotificationManager.success('Webhook secret generated');
  };

  if (test_telegram) {
    test_telegram.addEventListener('click', testTelegramClick);
  }
  if (generate_telegram_webhook_secret) {
    generate_telegram_webhook_secret.addEventListener('click', generateTelegramWebhookSecretClick);
  }
  if (set_telegram_webhook) {
    set_telegram_webhook.addEventListener('click', setTelegramWebhookClick);
  }
  if (delete_telegram_webhook) {
    delete_telegram_webhook.addEventListener('click', deleteTelegramWebhookClick);
  }

  // Return cleanup function
  return () => {
    if (test_telegram) {
      test_telegram.removeEventListener('click', testTelegramClick);
    }
    if (generate_telegram_webhook_secret) {
      generate_telegram_webhook_secret.removeEventListener('click', generateTelegramWebhookSecretClick);
    }
    if (set_telegram_webhook) {
      set_telegram_webhook.removeEventListener('click', setTelegramWebhookClick);
    }
    if (delete_telegram_webhook) {
      delete_telegram_webhook.removeEventListener('click', deleteTelegramWebhookClick);
    }
  };
}

function initAiChatConsole(element) {
  const ai_chat_messages = element.querySelector('#ai_chat_messages');
  const ai_chat_input = element.querySelector('#ai_chat_input');
  const ai_chat_send = element.querySelector('#ai_chat_send');
  const ai_chat_clear = element.querySelector('#ai_chat_clear');

  if (!ai_chat_messages) {
    return () => {};
  }

  const chatState = {
    loading: false,
    conversationId: '',
    handoffStatus: '',
    handoffPollTimer: null,
    capabilities: null,
    messages: [],
    messagesActionBound: false
  };

  const starterMessage = () => {
    const configured = String(chatState.capabilities?.messages?.starter_message || '').trim();
    if (configured !== '') {
      return configured;
    }
    const fallback = String(chatState.capabilities?.chat_ui?.starter_default || '').trim();
    if (fallback !== '') {
      return fallback;
    }
    return 'Hello! Type /help to see all commands — for example /search topic or /contact your message to staff.';
  };

  const applyChatUiFromCapabilities = () => {
    const ui = chatState.capabilities?.chat_ui;
    if (!ui || typeof ui !== 'object') {
      return;
    }
    const labelEl = element.querySelector('label[for="ai_chat_input"]');
    if (labelEl && ui.composer_label) {
      labelEl.textContent = ui.composer_label;
    }
    if (ai_chat_send && ui.send) {
      ai_chat_send.setAttribute('aria-label', ui.send);
      ai_chat_send.setAttribute('title', ui.send);
    }
    updateComposerPlaceholder();
  };

  const updateComposerPlaceholder = (forceHandoff = false) => {
    if (!ai_chat_input) {
      return;
    }
    const ui = chatState.capabilities?.chat_ui || {};
    const active = forceHandoff
      || (chatState.handoffStatus && chatState.handoffStatus !== 'closed');
    ai_chat_input.placeholder = active
      ? (ui.composer_placeholder_handoff || 'Type your message to staff…')
      : (ui.composer_placeholder || 'Type /help for commands — e.g. /search topic, /contact your note');
  };

  const stopHandoffPolling = () => {
    if (chatState.handoffPollTimer !== null) {
      window.clearInterval(chatState.handoffPollTimer);
      chatState.handoffPollTimer = null;
    }
  };

  const handoffNoticeText = (status) => {
    const ui = chatState.capabilities?.chat_ui || {};
    const normalized = String(status || '').trim().toLowerCase();
    if (normalized === 'accepted') {
      return ui.handoff_accepted || 'A staff member has accepted your request. Please wait for a reply.';
    }
    if (normalized === 'closed') {
      return ui.handoff_closed || 'This request was closed. You can send a new message if you need more help.';
    }
    return '';
  };

  const addHandoffNotice = (status, preferredText = '') => {
    const noticeText = String(preferredText || '').trim() || handoffNoticeText(status);
    if (noticeText === '') {
      return;
    }
    const last = chatState.messages[chatState.messages.length - 1];
    if (last && last.text === noticeText) {
      return;
    }
    addChatMessage({
      role: 'assistant',
      text: noticeText,
      notice: true,
      actions: []
    });
  };

  const pollHandoffProgress = async () => {
    if (!chatState.conversationId || !chatState.handoffStatus || chatState.handoffStatus === 'closed') {
      stopHandoffPolling();
      return;
    }
    try {
      const params = new URLSearchParams({
        conversation_id: chatState.conversationId,
        current_status: chatState.handoffStatus
      });
      const response = await ApiService.get(`../api/index/chat/handoffProgress?${params.toString()}`);
      const parsed = unwrapApiResponse(response);
      const payload = parsed.data && typeof parsed.data === 'object' ? parsed.data : {};
      if (!parsed.success || !payload.item) {
        return;
      }
      const nextStatus = String(payload.item.status || '').trim().toLowerCase();
      if (nextStatus === '' || nextStatus === chatState.handoffStatus) {
        if (nextStatus === 'closed') {
          stopHandoffPolling();
          updateComposerPlaceholder();
        }
        return;
      }
      chatState.handoffStatus = nextStatus;
      updateComposerPlaceholder();
      const statusMessage = String(payload.status_message || '').trim();
      addHandoffNotice(nextStatus, statusMessage);
      if (nextStatus === 'closed') {
        stopHandoffPolling();
      }
    } catch (err) {
      // Ignore transient polling errors.
    }
  };

  const syncHandoffPolling = () => {
    if (!chatState.conversationId || !chatState.handoffStatus || chatState.handoffStatus === 'closed') {
      stopHandoffPolling();
      updateComposerPlaceholder();
      return;
    }
    updateComposerPlaceholder();
    if (chatState.handoffPollTimer !== null) {
      return;
    }
    chatState.handoffPollTimer = window.setInterval(() => {
      pollHandoffProgress();
    }, 15000);
    pollHandoffProgress();
  };

  const renderBubbleActionsHtml = (message) => {
    if (message.role !== 'assistant' || !Array.isArray(message.actions) || message.actions.length === 0) {
      return '';
    }
    let html = '<div class="ai-chat-console__bubble-actions">';
    message.actions.forEach((action) => {
      if (!action || !action.type) {
        return;
      }
      if (action.type === 'handoff_note') {
        html += `<button type="button" class="ai-chat-console__bubble-action" data-chat-act="handoff">${Utils.string.escape(action.label || action.value || '')}</button>`;
        return;
      }
      if (action.type !== 'prompt' || !action.value) {
        return;
      }
      const behavior = String(action.behavior || 'send').toLowerCase();
      const act = behavior === 'compose' ? 'compose' : 'send';
      const enc = encodeURIComponent(String(action.value));
      html += `<button type="button" class="ai-chat-console__bubble-action" data-chat-act="${act}" data-chat-val="${enc}">${Utils.string.escape(action.label || action.value)}</button>`;
    });
    html += '</div>';
    return html;
  };

  const bindChatMessageActionClicks = () => {
    if (chatState.messagesActionBound) {
      return;
    }
    chatState.messagesActionBound = true;
    ai_chat_messages.addEventListener('click', (event) => {
      const btn = event.target.closest('[data-chat-act]');
      if (!btn || !ai_chat_messages.contains(btn)) {
        return;
      }
      const act = btn.getAttribute('data-chat-act');
      if (act === 'handoff') {
        updateComposerPlaceholder(true);
        if (ai_chat_input) {
          ai_chat_input.focus();
        }
        return;
      }
      if (act === 'compose') {
        const raw = btn.getAttribute('data-chat-val') || '';
        let value = '';
        try {
          value = decodeURIComponent(raw);
        } catch (e) {
          value = raw;
        }
        if (ai_chat_input) {
          ai_chat_input.value = value;
          ai_chat_input.focus();
        }
        return;
      }
      if (act === 'send') {
        const raw = btn.getAttribute('data-chat-val') || '';
        let value = '';
        try {
          value = decodeURIComponent(raw);
        } catch (e) {
          value = raw;
        }
        sendChatMessage(value);
      }
    });
  };

  const formatShortLinkLabel = (url) => {
    try {
      const parsed = new URL(String(url), window.location.origin);
      const path = decodeURIComponent(parsed.pathname || '/');
      const visible = `${parsed.host}${path}${parsed.search ? '?...' : ''}`;

      return visible.length > 44 ? `${visible.slice(0, 41)}...` : visible;
    } catch (error) {
      const fallback = String(url || '');
      return fallback.length > 44 ? `${fallback.slice(0, 41)}...` : fallback;
    }
  };

  const renderChatText = (text) => {
    const source = String(text || '');
    const pattern = /https?:\/\/[^\s<>"]+/g;
    let html = '';
    let lastIndex = 0;
    let match = pattern.exec(source);

    while (match) {
      const url = match[0];
      const index = match.index;
      html += Utils.string.escape(source.slice(lastIndex, index));
      html += `<a class="ai-chat-console__inline-link" href="${Utils.string.escape(url)}" target="_blank" rel="noopener noreferrer" title="${Utils.string.escape(url)}">${Utils.string.escape(formatShortLinkLabel(url))}</a>`;
      lastIndex = index + url.length;
      match = pattern.exec(source);
    }

    html += Utils.string.escape(source.slice(lastIndex));

    return html.replace(/\n/g, '<br>');
  };

  const shouldRenderChatText = (message) => {
    if (!message || !message.text) {
      return false;
    }

    return true;
  };

  const renderChatCards = (cards, hasLeadingText = true) => {
    if (!Array.isArray(cards) || cards.length === 0) {
      return '';
    }

    const ui = chatState.capabilities?.chat_ui || {};
    const defaultTitle = ui.card_default_title || 'Result';
    const openLabel = ui.open_link || 'Open';

    return `<div class="ai-chat-console__cards${hasLeadingText ? '' : ' ai-chat-console__cards--only'}">${cards.map((card) => {
      const link = card.url
        ? `<a class="ai-chat-console__card-link" href="${Utils.string.escape(card.url)}" target="_blank" rel="noopener noreferrer">${Utils.string.escape(openLabel)}</a>`
        : '';
      const meta = [card.module, card.date].filter(Boolean).map((v) => Utils.string.escape(v)).join(' • ');
      return `
        <article class="ai-chat-console__card">
          <h4>${Utils.string.escape(card.title || defaultTitle)}</h4>
          ${card.description ? `<p>${Utils.string.escape(card.description)}</p>` : ''}
          ${meta ? `<p class="ai-chat-console__card-meta">${meta}</p>` : ''}
          ${link}
        </article>
      `;
    }).join('')}</div>`;
  };

  const renderChatMessages = () => {
    if (!ai_chat_messages) {
      return;
    }

    ai_chat_messages.innerHTML = chatState.messages.map((message) => {
      const showText = shouldRenderChatText(message);
      const noticeClass = message.notice ? ' ai-chat-console__message--notice' : '';

      return `
      <article class="ai-chat-console__message ai-chat-console__message--${message.role}${message.error ? ' ai-chat-console__message--error' : ''}${noticeClass}">
        <div class="ai-chat-console__bubble">
          ${showText ? `<p class="ai-chat-console__text">${renderChatText(message.text)}</p>` : ''}
          ${renderChatCards(message.cards, showText)}
          ${renderBubbleActionsHtml(message)}
        </div>
      </article>
    `;
    }).join('');

    ai_chat_messages.scrollTop = ai_chat_messages.scrollHeight;
  };

  const addChatMessage = (message) => {
    chatState.messages.push({
      role: message.role === 'user' ? 'user' : 'assistant',
      text: String(message.text || '').trim(),
      error: !!message.error,
      notice: !!message.notice,
      cards: Array.isArray(message.cards) ? message.cards : [],
      actions: Array.isArray(message.actions) ? message.actions : []
    });
    chatState.messages = chatState.messages.slice(-20);
    renderChatMessages();
  };

  const chatHistoryPayload = () => chatState.messages.slice(-12).map((message) => ({
    role: message.role,
    content: message.text
  }));

  const setChatBusy = (busy) => {
    chatState.loading = busy;
    if (ai_chat_send) {
      setBusyButton(ai_chat_send, Now.translate('Sending...'), busy);
    }
    if (ai_chat_input) {
      ai_chat_input.disabled = busy;
    }
  };

  async function sendChatMessage(rawText) {
    const text = typeof rawText === 'string' ? rawText.trim() : '';
    if (!text || chatState.loading) {
      return;
    }

    addChatMessage({role: 'user', text});
    if (ai_chat_input) {
      ai_chat_input.value = '';
    }
    setChatBusy(true);

    try {
      const response = await ApiService.post('../api/index/chat/message', {
        channel: 'web',
        message: text,
        conversation_id: chatState.conversationId,
        history: chatHistoryPayload()
      });
      const parsed = unwrapApiResponse(response);
      const data = parsed.data?.data || parsed.data;
      const payload = typeof data === 'object' ? data : {};

      if (!parsed.success) {
        throw new Error(parsed.message || 'Chat request failed');
      }

      chatState.conversationId = payload.conversation_id || chatState.conversationId;
      if (payload.meta && payload.meta.handoff && typeof payload.meta.handoff === 'object') {
        chatState.handoffStatus = String(payload.meta.handoff.status || 'open').trim().toLowerCase();
        syncHandoffPolling();
        updateComposerPlaceholder();
      }
      const ui = chatState.capabilities?.chat_ui || {};
      addChatMessage({
        role: 'assistant',
        text: payload.message || parsed.message || ui.error_empty_reply || 'No response',
        cards: Array.isArray(payload.cards) ? payload.cards : [],
        actions: Array.isArray(payload.actions) ? payload.actions : []
      });
    } catch (error) {
      const ui = chatState.capabilities?.chat_ui || {};
      addChatMessage({
        role: 'assistant',
        text: extractApiErrorMessage(error, ui.error_send || 'Chat request failed'),
        error: true,
        actions: []
      });
    } finally {
      setChatBusy(false);
    }
  }

  const clearChatConsole = () => {
    stopHandoffPolling();
    chatState.conversationId = '';
    chatState.handoffStatus = '';
    chatState.messages = [];
    renderChatMessages();
    addChatMessage({
      role: 'assistant',
      text: starterMessage(),
      actions: []
    });
    updateComposerPlaceholder();
  };

  const initChatSession = async () => {
    bindChatMessageActionClicks();

    try {
      const response = await ApiService.get('../api/index/chat/capabilities');
      const parsed = unwrapApiResponse(response);
      if (!parsed.success) {
        throw new Error(parsed.message || 'Unable to load chat capabilities');
      }

      chatState.capabilities = parsed.data;
      applyChatUiFromCapabilities();
    } catch (err) {
      NotificationManager.error(extractApiErrorMessage(err, Now.translate('Chat capabilities unavailable')));
    }

    clearChatConsole();
  };

  const sendChatClick = () => {
    sendChatMessage(ai_chat_input?.value || '');
  };

  const chatInputKeydown = (event) => {
    if (event.key === 'Enter' && !event.shiftKey) {
      event.preventDefault();
      sendChatMessage(ai_chat_input?.value || '');
    }
  };

  if (ai_chat_send) {
    ai_chat_send.addEventListener('click', sendChatClick);
  }
  if (ai_chat_clear) {
    ai_chat_clear.addEventListener('click', clearChatConsole);
  }
  if (ai_chat_input) {
    ai_chat_input.addEventListener('keydown', chatInputKeydown);
  }

  initChatSession();

  return () => {
    if (ai_chat_send) {
      ai_chat_send.removeEventListener('click', sendChatClick);
    }
    if (ai_chat_clear) {
      ai_chat_clear.removeEventListener('click', clearChatConsole);
    }
    if (ai_chat_input) {
      ai_chat_input.removeEventListener('keydown', chatInputKeydown);
    }
    stopHandoffPolling();
  };
}

function initAiSettings(element, data) {
  const payload = data && typeof data === 'object' ? data : {};
  const state = payload.data && typeof payload.data === 'object' && !Array.isArray(payload.data)
    ? payload.data
    : payload.state && typeof payload.state === 'object'
      ? payload.state
      : payload;
  const ai_provider = element.querySelector('#ai_provider');
  const ai_edit_provider = element.querySelector('#ai_edit_provider');
  const ai_model = element.querySelector('#ai_model');
  const ai_custom_model_field = element.querySelector('#ai_custom_model_field');
  const ai_custom_model = element.querySelector('#ai_custom_model');
  const ai_api_key = element.querySelector('#ai_api_key');
  const ai_api_url = element.querySelector('#ai_api_url');
  const ai_max_tokens = element.querySelector('#ai_max_tokens');
  const ai_temperature = element.querySelector('#ai_temperature');
  const ai_deepseek_fields = element.querySelector('#ai_deepseek_fields');
  const ai_thinking_enabled = element.querySelector('#ai_thinking_enabled');
  const ai_reasoning_effort = element.querySelector('#ai_reasoning_effort');
  const test_ai = element.querySelector('#test_ai');
  const providerDefaults = state && typeof state.ai_provider_defaults === 'object' ? state.ai_provider_defaults : {};
  const providerState = state && typeof state.ai_connections === 'object'
    ? JSON.parse(JSON.stringify(state.ai_connections))
    : {};
  const initialProvider = ai_provider?.value || state?.ai_provider || 'openai';
  if (ai_edit_provider && ai_edit_provider.value !== initialProvider) {
    ai_edit_provider.value = initialProvider;
  }
  let currentProvider = initialProvider;

  const getProviderMeta = (provider) => provider && providerDefaults[provider] ? providerDefaults[provider] : {};

  const getProviderModels = (provider) => {
    const meta = getProviderMeta(provider);
    return Array.isArray(meta.models) ? meta.models : [];
  };

  const defaultValue = (value, fallback) => (value !== undefined && value !== null && value !== '' ? String(value) : String(fallback));

  const rememberProviderState = (provider) => {
    if (!provider) {
      return;
    }
    const meta = getProviderMeta(provider);
    let apiUrl = ai_api_url ? ai_api_url.value.trim() : '';
    if (apiUrl === (meta.default_api_url || '')) {
      apiUrl = '';
    }
    providerState[provider] = {
      model: ai_model && ai_model.value !== '__custom__' ? ai_model.value : '',
      model_option: ai_model ? ai_model.value : '',
      custom_model: ai_custom_model ? ai_custom_model.value.trim() : '',
      use_custom_model: ai_model && ai_model.value === '__custom__' ? 1 : 0,
      api_key: ai_api_key ? ai_api_key.value : '',
      has_api_key: (ai_api_key && ai_api_key.value !== '') ? true : !!(providerState[provider] && providerState[provider].has_api_key),
      api_url: apiUrl,
      max_tokens: ai_max_tokens ? ai_max_tokens.value : '',
      temperature: ai_temperature ? ai_temperature.value : '',
      thinking_enabled: ai_thinking_enabled && ai_thinking_enabled.checked ? 1 : 0,
      reasoning_effort: ai_reasoning_effort ? ai_reasoning_effort.value : 'high'
    };
  };

  const normalizeProviderState = (provider) => {
    const meta = getProviderMeta(provider);
    const models = getProviderModels(provider);
    const draft = providerState[provider] || {};
    let modelOption = draft.model_option || '';
    let customModel = draft.custom_model || '';

    if (!modelOption) {
      if (draft.use_custom_model && customModel) {
        modelOption = '__custom__';
      } else if (draft.model && models.includes(draft.model)) {
        modelOption = draft.model;
      } else if (draft.model) {
        modelOption = '__custom__';
        customModel = draft.model;
      } else {
        modelOption = meta.default_model || models[0] || '__custom__';
      }
    }

    if (modelOption !== '__custom__' && modelOption && !models.includes(modelOption)) {
      customModel = modelOption;
      modelOption = '__custom__';
    }

    if (modelOption === '__custom__' && !customModel && draft.model && !models.includes(draft.model)) {
      customModel = draft.model;
    }

    return {
      api_key: draft.api_key || '',
      api_url: draft.api_url || meta.default_api_url || '',
      model_option: modelOption,
      custom_model: customModel,
      max_tokens: defaultValue(draft.max_tokens, state?.ai_max_tokens ?? 1024),
      temperature: defaultValue(draft.temperature, state?.ai_temperature ?? 0.7),
      thinking_enabled: draft.thinking_enabled !== undefined && draft.thinking_enabled !== ''
        ? Number(draft.thinking_enabled) === 1
        : Number(state?.ai_thinking_enabled ?? 0) === 1,
      reasoning_effort: draft.reasoning_effort || state?.ai_reasoning_effort || meta.default_reasoning_effort || 'high'
    };
  };

  const renderModelOptions = (provider, selectedValue) => {
    if (!ai_model) {
      return;
    }

    const meta = getProviderMeta(provider);
    const models = getProviderModels(provider);
    const options = models.map((model) => ({
      value: model,
      text: model === meta.default_model ? `${model} (${Now.translate('Default')})` : model
    }));
    options.push({value: '__custom__', text: Now.translate('Custom')});

    SelectElementFactory.updateOptions(ai_model, options, false);

    const fallback = meta.default_model || models[0] || '__custom__';
    ai_model.value = selectedValue && (selectedValue === '__custom__' || models.includes(selectedValue)) ? selectedValue : fallback;
  };

  const renderModelGuidance = (provider) => {
    const meta = getProviderMeta(provider);
    if (ai_api_key) {
      const hasKey = !!(providerState[provider] && providerState[provider].has_api_key);
      ai_api_key.placeholder = hasKey
        ? Now.translate('A key is saved — leave blank to keep it')
        : (meta.local ? Now.translate('Not required for local models') : Now.translate('Enter API key'));
    }
    if (ai_api_url) {
      ai_api_url.placeholder = meta.default_api_url || '';
    }
    if (ai_custom_model) {
      ai_custom_model.placeholder = meta.default_model || 'Enter exact model ID';
    }
  };

  const toggleCustomModel = () => {
    const showCustom = ai_model && ai_model.value === '__custom__';
    if (ai_custom_model_field) {
      ai_custom_model_field.classList.toggle('hidden', !showCustom);
    }
    if (ai_custom_model) {
      ai_custom_model.disabled = !showCustom;
    }
  };

  const toggleDeepSeekFields = (provider) => {
    const showDeepSeek = provider === 'deepseek';
    if (ai_deepseek_fields) {
      ai_deepseek_fields.classList.toggle('hidden', !showDeepSeek);
    }
    if (ai_thinking_enabled) {
      ai_thinking_enabled.disabled = !showDeepSeek;
    }
    if (ai_reasoning_effort) {
      ai_reasoning_effort.disabled = !showDeepSeek;
    }
  };

  const applyProviderState = (provider) => {
    const current = normalizeProviderState(provider);

    renderModelOptions(provider, current.model_option);
    if (ai_api_key) {
      // The saved key is never sent to the browser — keep the field empty; the
      // placeholder (set in renderModelGuidance) shows whether a key is stored.
      ai_api_key.value = '';
    }
    if (ai_api_url) {
      ai_api_url.value = current.api_url;
    }
    if (ai_custom_model) {
      ai_custom_model.value = current.custom_model;
    }
    if (ai_max_tokens) {
      ai_max_tokens.value = current.max_tokens;
    }
    if (ai_temperature) {
      ai_temperature.value = current.temperature;
    }
    if (ai_thinking_enabled) {
      ai_thinking_enabled.checked = !!current.thinking_enabled;
    }
    if (ai_reasoning_effort) {
      ai_reasoning_effort.value = current.reasoning_effort === 'max' ? 'max' : 'high';
    }

    renderModelGuidance(provider);
    toggleCustomModel();
    toggleDeepSeekFields(provider);
  };

  const providerChange = () => {
    rememberProviderState(currentProvider);
    currentProvider = ai_edit_provider?.value || 'openai';
    applyProviderState(currentProvider);
  };

  applyProviderState(currentProvider);

  const modelChange = () => {
    toggleCustomModel();
  };

  if (ai_edit_provider) {
    ai_edit_provider.addEventListener('change', providerChange);
  }
  if (ai_model) {
    ai_model.addEventListener('change', modelChange);
  }

  const testAiClick = async () => {
    if (!test_ai) {
      return;
    }

    const provider = ai_edit_provider?.value || currentProvider || '';
    const model = ai_model?.value || '';
    const customModel = ai_custom_model?.value.trim() || '';

    if (model === '__custom__' && !customModel) {
      NotificationManager.error('{LNG_Please fill in} {LNG_Custom Model}');
      return;
    }

    rememberProviderState(currentProvider);

    const api_key = ai_api_key?.value || '';
    const api_url = ai_api_url?.value || '';
    const max_tokens = ai_max_tokens?.value || '';
    const temperature = ai_temperature?.value || '';

    test_ai.disabled = true;
    const originalText = test_ai.innerHTML;
    test_ai.innerHTML = '<span class="spinner"></span> ' + Now.translate('{LNG_Testing}...');

    try {
      const response = await ApiService.post('../api/index/settings/testAi', {
        ai_provider: ai_provider?.value || provider,
        ai_edit_provider: provider,
        ai_api_key: api_key,
        ai_api_url: api_url,
        ai_model: model,
        ai_custom_model: customModel,
        ai_max_tokens: max_tokens,
        ai_temperature: temperature,
        ai_thinking_enabled: ai_thinking_enabled && ai_thinking_enabled.checked ? 1 : 0,
        ai_reasoning_effort: ai_reasoning_effort?.value || 'high'
      });

      if (response.success) {
        NotificationManager.success(response.data?.message || response.message || Now.translate('AI connection test successful'));
      } else {
        NotificationManager.error(response.data?.message || response.message || Now.translate('AI connection test failed'));
      }
    } catch (error) {
      NotificationManager.error(Now.translate('AI connection test failed'));
    } finally {
      test_ai.disabled = false;
      test_ai.innerHTML = originalText;
    }
  };

  if (test_ai) {
    test_ai.addEventListener('click', testAiClick);
  }

  return () => {
    if (ai_edit_provider) {
      ai_edit_provider.removeEventListener('change', providerChange);
    }
    if (ai_model) {
      ai_model.removeEventListener('change', modelChange);
    }
    if (test_ai) {
      test_ai.removeEventListener('click', testAiClick);
    }
  };
}

function initAiChatPage(element, data) {
  return initAiChatConsole(element);
}
function initAiOcrPage(element, data) {
  const fileInput = element.querySelector('#ai_ocr_file');
  const documentType = element.querySelector('#ai_ocr_document_type');
  const visionModel = element.querySelector('#ai_ocr_vision_model');
  const submitButton = element.querySelector('#ai_ocr_submit');
  const rawTextArea = element.querySelector('#ai_ocr_raw_text');
  const structuredArea = element.querySelector('#ai_ocr_structured');
  const metaArea = element.querySelector('#ai_ocr_meta');

  if (!fileInput || !submitButton || !rawTextArea || !structuredArea || !metaArea) {
    return () => {};
  }

  const parseClick = async () => {
    const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
    if (!file) {
      NotificationManager.error(Now.translate('Please choose a file'));
      return;
    }

    const formData = new FormData();
    formData.append('file', file);
    formData.append('document_type', (documentType?.value || 'auto').trim());
    const modelText = (visionModel?.value || '').trim();
    if (modelText !== '') {
      formData.append('vision_model', modelText);
    }

    setBusyButton(submitButton, Now.translate('Processing...'), true);
    try {
      const response = await fetch('../api/index/ocr/parse', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json'
        }
      });

      let payload = null;
      try {
        payload = await response.json();
      } catch (jsonError) {
        payload = null;
      }

      if (!response.ok || !payload || payload.success !== true) {
        const fallback = Now.translate('OCR request failed');
        const message = firstMessage(payload?.message, payload?.error, fallback);
        throw new Error(message || fallback);
      }

      const result = payload.data && typeof payload.data === 'object' ? payload.data : {};
      rawTextArea.value = String(result.raw_text || '');
      structuredArea.value = JSON.stringify(result.structured || {}, null, 2);
      metaArea.value = JSON.stringify({
        engine: result.engine || '',
        provider: result.provider || '',
        structured_engine: result.structured_engine || '',
        ...(result.meta || {})
      }, null, 2);

      NotificationManager.success(payload.message || Now.translate('OCR completed'));
    } catch (error) {
      NotificationManager.error(extractApiErrorMessage(error, Now.translate('OCR failed')));
    } finally {
      setBusyButton(submitButton, '', false);
    }
  };

  submitButton.addEventListener('click', parseClick);

  return () => {
    submitButton.removeEventListener('click', parseClick);
  };
}

function firstMessage(...candidates) {
  for (const candidate of candidates) {
    if (typeof candidate === 'string' && candidate.trim() !== '') {
      return candidate.trim();
    }
  }
  return '';
}

function setBusyButton(button, busyText, busy) {
  if (!button) {
    return;
  }
  if (busy) {
    button.dataset.originalText = button.innerHTML;
    button.disabled = true;
    button.innerHTML = '<span class="spinner"></span> ' + busyText;
  } else {
    button.disabled = false;
    button.innerHTML = button.dataset.originalText || button.innerHTML;
  }
}

function unwrapApiResponse(response) {
  const raw = response && typeof response === 'object' ? response.data : null;
  const payload = raw && typeof raw === 'object' && !Array.isArray(raw) ? raw : null;

  let dataObject = raw;
  if (payload && payload.data !== undefined) {
    dataObject = payload.data;
  }

  const payloadSuccess = payload && typeof payload.success === 'boolean' ? payload.success : null;
  const responseSuccess = Boolean(response?.success);

  return {
    success: payloadSuccess === null ? responseSuccess : (responseSuccess && payloadSuccess),
    message: firstMessage(
      payload?.message,
      payload?.error,
      typeof raw === 'string' ? raw : '',
      response?.statusText,
      response?.message
    ),
    data: dataObject,
    raw
  };
}

function extractApiErrorMessage(error, fallback) {
  const responseData = error?.response?.data;
  const localData = error?.data;

  const message = firstMessage(
    responseData?.message,
    responseData?.error,
    typeof responseData === 'string' ? responseData : '',
    localData?.message,
    localData?.error,
    typeof localData === 'string' ? localData : '',
    error?.response?.message,
    error?.response?.statusText,
    error?.message,
    fallback
  );

  return message || fallback;
}

function initThemeSettingsAssistant(element, data) {
  const promptInput = element.querySelector('#theme_prompt');
  const suggestButton = element.querySelector('#ai_suggest_theme');
  const colorFields = [
    'ColorBackground',
    'ColorText',
    'ColorPrimary',
    'ColorInfo',
    'HeaderColorBackground',
    'HeaderColorText',
    'SidebarColorBackground',
    'SidebarColorText',
    'MenuHighlightBg',
    'MenuHighlightText',
    'SidemenuButtonBorderTop',
    'SidemenuButtonBorderBottom',
    'FooterColorBackground',
    'FooterColorText'
  ];

  if (!suggestButton) {
    return () => {};
  }

  const payload = data && typeof data === 'object' ? data : {};
  const state = payload.data && typeof payload.data === 'object' && !Array.isArray(payload.data)
    ? payload.data
    : payload.state && typeof payload.state === 'object'
      ? payload.state
      : payload;
  const assistantSection = suggestButton.closest('fieldset');
  if (assistantSection) {
    assistantSection.hidden = Number(state.ai_enabled) !== 1;
  }

  const applyColorsToForm = (colors) => {
    colorFields.forEach((field) => {
      const input = element.querySelector(`#${field}`);
      const value = colors && typeof colors === 'object' ? colors[field] : '';

      if (input && value != null) {
        const nextValue = typeof value === 'string' ? value.trim() : value;
        input.value = nextValue;

        if (nextValue === '') {
          input.removeAttribute('value');
        } else {
          input.setAttribute('value', nextValue);
        }

        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
      }
    });
  };

  const suggestThemeClick = async () => {
    const prompt = promptInput?.value?.trim() || '';
    if (prompt === '') {
      NotificationManager.error(Now.translate('Please fill in') + ' ' + Now.translate('Design Brief'));
      return;
    }

    setBusyButton(suggestButton, Now.translate('{LNG_Generating}…'), true);
    try {
      const response = await ApiService.post('../api/index/settings/suggestTheme', {
        theme_prompt: prompt
      });
      const result = unwrapApiResponse(response);

      if (!result.success) {
        const errMsg = result.message || Now.translate('Failed to suggest theme');
        NotificationManager.error(errMsg);
        return;
      }

      const suggestion = result?.data?.data?.suggestion || result?.data?.suggestion || null;
      if (!suggestion || typeof suggestion !== 'object') {
        const errMsg = Now.translate('Theme suggestion response is missing suggestion data');
        NotificationManager.error(errMsg);
        return;
      }

      applyColorsToForm(suggestion.colors || {});

      const successMessage = result.message || Now.translate('Theme suggestion generated. Review the colors and click Save.');
      const suggestionSummary = [suggestion.name, suggestion.description].filter((value) => typeof value === 'string' && value.trim() !== '').join(' - ');

      NotificationManager.success(suggestionSummary ? `${successMessage} ${suggestionSummary}` : successMessage);
    } catch (error) {
      NotificationManager.error(extractApiErrorMessage(error, Now.translate('Failed to suggest theme')));
    } finally {
      setBusyButton(suggestButton, '', false);
    }
  };

  suggestButton.addEventListener('click', suggestThemeClick);

  return () => {
    suggestButton.removeEventListener('click', suggestThemeClick);
  };
}

/**
 * Attach a language-change handler that reloads the form with the selected language,
 * and a copy-to-language handler. Used by forms where content is per-language file
 * (intro, maintenance) rather than per-record database entries.
 *
 * @param {HTMLElement} element - Form root element
 *
 * @returns {Function} Cleanup function
 */
function makeLanguageReloadForm(element) {
  const languageSelect = element.querySelector('#language');
  if (!languageSelect) return () => {};

  // Reload form data for the chosen language
  const onLanguageChange = async () => {
    const lang = languageSelect.value;
    if (!lang) return;

    const url = new URL(window.location.href);
    url.searchParams.set('language', lang);
    window.location.href = url.toString();
  };

  languageSelect.addEventListener('change', onLanguageChange);

  return () => {
    languageSelect.removeEventListener('change', onLanguageChange);
  };
}

function initMaintenanceForm(element, data) {
  return makeLanguageReloadForm(element);
}

function initIntroForm(element, data) {
  return makeLanguageReloadForm(element);
}

function initModuleForm(element, data) {
  return makeCopyButton(element, '../api/index/adminmodule/copy', 'Please save the module first');
}

/**
 * Web pages list: only managers (admin / can_config) create pages — page writers
 * (can_write_page) edit the pages open to them.
 */
function initPagesList(element) {
  const user = Now.getManager('auth')?.getUser?.();
  const canManage = user?.status === 1 || !!user?.permission?.includes('can_config');
  if (!canManage) {
    element.querySelector('#add_page')?.remove();
  }
}

function initPageForm(element, data) {
  return makeCopyButton(element, '../api/index/adminpage/copy', 'Please save the page first');
}

function initMailTemplateForm(element, data) {
  return makeCopyButton(element, '../api/index/mailtemplate/copy', 'Please save the template first');
}

/**
 * Menu form: show/hide action-dependent fields and handle copy button
 */
function initMenuForm(element, data) {
  const actionSelect = element.querySelector('#menu_action');
  const fieldIndexId = element.querySelector('#field_index_id');
  const fieldMenuUrl = element.querySelector('#field_menu_url');
  const fieldMenuTarget = element.querySelector('#field_menu_target');
  const menuParent = element.querySelector('#parent');
  const menuType = element.querySelector('#type');
  const menuOrder = element.querySelector('#menu_order');
  const menuId = parseInt(element.querySelector('[name="id"]')?.value || '0');

  let _updateMenuParentTimer = null;
  const updateMenuParent = () => {
    clearTimeout(_updateMenuParentTimer);
    _updateMenuParentTimer = setTimeout(async () => {
      if (parseInt(menuType.value) === 0) {
        SelectElementFactory.clearOptions(menuOrder, false);
        return;
      }

      try {
        const response = await ApiService.post('../api/index/adminmenu/menus', {
          parent: menuParent.value,
        });

        if (!response.success) {
          NotificationManager.error(response.message || Now.translate('Failed to load menu'));
          return;
        }

        // Convert plain object {id: text} → [{value, text}] preserving API insertion order
        // (cannot pass plain object directly - SelectElementFactory sorts numeric keys)
        const data = response.data.data || {};

        // Find the item just before menuId in the ordered list
        let prevId = null; // null = menuId is first → "First position"
        let foundMenuId = false;
        for (const [value] of Object.entries(data)) {
          const id = value.replace(/^O_/, '');
          if (String(id) === String(menuId)) {
            foundMenuId = true;
            break;
          }
          prevId = id;
        }

        // Build options, skip the menuId item itself
        const options = [];
        Object.entries(data).forEach(([value, text]) => {
          const id = value.replace(/^O_/, '');
          if (String(id) !== String(menuId)) {
            options.push({value: id, text});
          } else {
            options.push({value: id, text, disabled: true}); // Keep the current item in the list but disabled
          }
        });

        // Populate select (updateOptions auto-restores old value, so set correct value after)
        SelectElementFactory.updateOptions(menuOrder, options, false);

        // Select the item that was before menuId in the list
        if (foundMenuId) {
          menuOrder.value = prevId !== null ? prevId : '0';
        }

        // updateOptions saves current value before clearing and auto-restores if still exists
        SelectElementFactory.updateOptions(menuOrder, options, false);

      } catch (error) {
        NotificationManager.error(Now.translate('Failed to load menu'));
      }
    }, 150);
  };

  const updateActionFields = () => {
    const val = parseInt(actionSelect?.value ?? '-1', 10);
    if (fieldIndexId) fieldIndexId.classList.toggle('hidden', val !== 1);
    if (fieldMenuUrl) fieldMenuUrl.classList.toggle('hidden', val !== 2);
    if (fieldMenuTarget) fieldMenuTarget.classList.toggle('hidden', val !== 1 && val !== 2);
  };


  actionSelect.addEventListener('change', updateActionFields);
  updateActionFields();


  menuParent.addEventListener('change', updateMenuParent);
  menuType.addEventListener('change', updateMenuParent);
  updateMenuParent();

  const cleanupCopy = makeCopyButton(element, '../api/index/adminmenu/copy', 'Please save the menu item first');

  return () => {
    if (actionSelect) actionSelect.removeEventListener('change', updateActionFields);
    if (menuParent) menuParent.removeEventListener('change', updateMenuParent);
    if (menuType) menuType.removeEventListener('change', updateMenuParent);
    cleanupCopy();
    clearTimeout(_updateMenuParentTimer);
  };
}

/**
 * Theme Gallery - data-on-load callback
 * Renders color dots and wires up activate buttons.
 *
 * @param {HTMLElement} element  The API component container
 * @param {Object}      context  Template context (context.state = API data)
 */
function initThemeGallery(element, context) {
  const themes = context?.state?.themes || [];

  // Build a lookup of theme colors keyed by name
  const colorsMap = {};
  themes.forEach(t => {
    colorsMap[t.name] = t.colors || {};
  });

  // Render color dots inside each .theme-card__color-dots placeholder
  element.querySelectorAll('.theme-card__color-dots').forEach(dotsEl => {
    const themeName = dotsEl.getAttribute('data-colors');
    const colors = colorsMap[themeName];
    if (!colors) return;

    const primary = colors.primary;
    const accent = colors.accent;
    dotsEl.innerHTML = '';

    if (primary) {
      const dot = document.createElement('span');
      dot.className = 'theme-card__dot';
      dot.style.background = primary;
      dot.title = 'Primary';
      dotsEl.appendChild(dot);
    }
    if (accent && accent !== primary) {
      const dot = document.createElement('span');
      dot.className = 'theme-card__dot';
      dot.style.background = accent;
      dot.title = 'Accent';
      dotsEl.appendChild(dot);
    }
  });

  // Style color-swatch placeholders (for themes without screenshots)
  element.querySelectorAll('.theme-card').forEach(card => {
    const themeName = card.getAttribute('data-theme');
    const colors = colorsMap[themeName];
    if (!colors) return;

    const placeholder = card.querySelector('.theme-card__placeholder');
    if (placeholder) {
      placeholder.style.background = colors.background || '#f8fafc';
      const header = placeholder.querySelector('.theme-card__placeholder-header');
      if (header) header.style.background = colors.primary || '#6366f1';

      const bars = placeholder.querySelectorAll('.theme-card__placeholder-bar');
      if (bars[0]) {bars[0].style.background = colors.primary || '#6366f1'; bars[0].style.opacity = '0.5'; bars[0].style.width = '60%';}
      if (bars[1]) {bars[1].style.background = '#e2e8f0'; bars[1].style.width = '80%';}

      const dot = placeholder.querySelector('.theme-card__placeholder-dot');
      if (dot) dot.style.background = colors.accent || '#06b6d4';
    }
  });

  // Wire up activate buttons
  element.querySelectorAll('.theme-card__actions button[data-theme-activate]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const themeName = btn.dataset.theme;
      if (!themeName) return;

      btn.disabled = true;
      const originalText = btn.textContent;
      btn.textContent = Now.translate('{LNG_Activating}...');

      try {
        await httpAction.post('../api/index/themes/select', {theme: themeName});
      } catch (error) {
        NotificationManager.show({
          type: 'error',
          title: Now.translate('Error'),
          message: error.message || Now.translate('Could not activate theme')
        });
        btn.disabled = false;
        btn.textContent = originalText;
      }
    });
  });
}

function formatMenuArrow(cell, rawValue, rowData, attributes) {
  cell.innerHTML = '';
  if (attributes.field === 'move_left' && rawValue) {
    const button = document.createElement('a');
    button.className = 'icon-move_left';
    button.dataset.action = 'move_left';
    button.dataset.value = rawValue;
    button.title = Now.translate('Move submenu to the top');
    cell.appendChild(button);
  } else if (attributes.field === 'move_right' && rawValue) {
    const button = document.createElement('a');
    button.className = 'icon-move_right';
    button.dataset.action = 'move_right';
    button.dataset.value = rawValue;
    button.title = Now.translate('Move menu to submenu of the top');
    cell.appendChild(button);
  }
}

function initDatabaseBackupPage(element) {
  const root = element.closest('.content') || element;
  const tableList = root.querySelector('#db_table_list');
  const selectAll = root.querySelector('#db_select_all');
  const selectAllStructure = root.querySelector('#db_select_all_structure');
  const selectAllData = root.querySelector('#db_select_all_data');
  const exportBtn = root.querySelector('#db_export_btn');
  const importBtn = root.querySelector('#db_import_btn');
  const importScope = root.querySelector('#db_import_scope');
  const importFormat = root.querySelector('#db_import_format');
  const importFile = root.querySelector('#db_import_file');
  const overwriteInput = root.querySelector('#db_import_overwrite');
  const confirmInput = root.querySelector('#db_import_confirm');
  const progress = root.querySelector('#db_progress');
  const progressText = root.querySelector('#db_progress_text');
  const tableApiContainer = root.querySelector('#db_tables_container');

  if (!tableList || !exportBtn || !importBtn || !progress || !progressText) {
    return () => {};
  }

  const setProgress = (value, text) => {
    progress.value = Math.max(0, Math.min(100, Number(value) || 0));
    progressText.textContent = text || '';
  };

  const setRowStructureData = (table, checked) => {
    if (table === '') {
      return;
    }
    const structure = root.querySelector(`.db-structure-checkbox[data-table="${CSS.escape(table)}"]`);
    const data = root.querySelector(`.db-data-checkbox[data-table="${CSS.escape(table)}"]`);
    if (structure) {
      structure.checked = checked;
    }
    if (data) {
      data.checked = checked;
    }
  };

  const syncRowCheckbox = (table) => {
    if (table === '') {
      return;
    }
    const row = root.querySelector(`.db-row-checkbox[data-table="${CSS.escape(table)}"]`);
    const structure = root.querySelector(`.db-structure-checkbox[data-table="${CSS.escape(table)}"]`);
    const data = root.querySelector(`.db-data-checkbox[data-table="${CSS.escape(table)}"]`);
    if (row) {
      row.checked = !!structure?.checked && !!data?.checked;
    }
  };

  const getTableModes = () => {
    const modes = {};
    root.querySelectorAll('.db-structure-checkbox').forEach((structureEl) => {
      const table = structureEl.getAttribute('data-table') || '';
      if (table === '') {
        return;
      }
      const dataEl = root.querySelector(`.db-data-checkbox[data-table="${CSS.escape(table)}"]`);
      const hasStructure = structureEl.checked;
      const hasData = !!dataEl?.checked;
      if (!hasStructure && !hasData) {
        return;
      }
      modes[table] = {
        structure: hasStructure,
        data: hasData
      };
    });
    return modes;
  };

  const getSelectedTables = () => Object.keys(getTableModes());

  const detectFilename = (response) => {
    const disposition = response.headers.get('Content-Disposition') || '';
    const utf8 = disposition.match(/filename\*=UTF-8''([^;]+)/i);
    if (utf8 && utf8[1]) {
      return decodeURIComponent(utf8[1]);
    }
    const plain = disposition.match(/filename="?([^";]+)"?/i);
    if (plain && plain[1]) {
      return plain[1];
    }
    const stamp = Utils.date.format(new Date(), 'YYYY-MM-DD-HHmmss', 'en');
    return `database-backup-${stamp}.sql`;
  };

  const triggerBlobDownload = (blob, filename) => {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
  };

  const exportClick = async () => {
    const tableModes = getTableModes();
    const selected = Object.keys(tableModes);
    if (selected.length === 0) {
      NotificationManager.error('Please select structure or data for at least one table');
      return;
    }

    exportBtn.disabled = true;
    setProgress(10, 'Preparing backup export...');

    try {
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const formBody = new URLSearchParams();
      formBody.set('scope', 'selected');
      formBody.set('tables', JSON.stringify(selected));
      formBody.set('table_modes', JSON.stringify(tableModes));
      if (csrfToken !== '') {
        formBody.set('_token', csrfToken);
      }

      const response = await fetch('../api/index/database/export', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/sql,application/octet-stream',
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          ...(csrfToken ? {'X-CSRF-Token': csrfToken} : {})
        },
        body: formBody.toString()
      });

      if (!response.ok) {
        const text = await response.text();
        throw new Error(text || 'Export failed');
      }

      const blob = await response.blob();
      // It is sent as it is produced, so a failure halfway shows only as a missing last line.
      if (!(await blob.slice(-64).text()).includes('SET FOREIGN_KEY_CHECKS=1;')) {
        throw new Error('Export failed: the backup file is incomplete');
      }
      const filename = detectFilename(response);
      triggerBlobDownload(blob, filename);

      setProgress(100, 'Backup file generated');
      NotificationManager.success('Backup generated successfully');
    } catch (error) {
      setProgress(0, 'Export failed');
      NotificationManager.error(extractApiErrorMessage(error, 'Export failed'));
    } finally {
      exportBtn.disabled = false;
    }
  };

  // A backup can be far larger than one request may carry, so it goes up in pieces. Only the first asks
  // for the CSRF token, which allows a limited number of uses: the id it answers with proves the rest.
  const uploadBackupFile = async (file) => {
    const send = async (body, csrfToken) => {
      const response = await fetch('../api/index/database/upload', {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          ...(csrfToken ? {'X-CSRF-Token': csrfToken} : {})
        }
      });
      if (response.status === 413) {
        return {tooLarge: true};
      }
      const payload = await response.json();
      if (!response.ok || !payload || payload.success !== true) {
        const failure = new Error(payload?.message || 'Upload failed');
        failure.fromServer = true;
        throw failure;
      }
      return payload.data;
    };

    const started = await send(new FormData(), document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '');
    let chunkSize = started.chunk_size;
    let offset = 0;
    let failures = 0;
    while (offset < file.size) {
      const piece = new FormData();
      piece.append('upload_id', started.upload_id);
      piece.append('offset', String(offset));
      piece.append('chunk', file.slice(offset, offset + chunkSize), 'chunk');
      try {
        const result = await send(piece, '');
        if (result.tooLarge) {
          if (chunkSize <= 65536) {
            const failure = new Error('Upload failed');
            failure.fromServer = true;
            throw failure;
          }
          chunkSize = Math.floor(chunkSize / 2);
          continue;
        }
        offset = result.received;
        failures = 0;
        setProgress(5 + Math.round((offset / file.size) * 45), 'Uploading backup file...');
      } catch (error) {
        // A dropped connection: send again, the server answers with how much it has.
        failures++;
        if (error.fromServer || failures > 5) {
          throw error;
        }
        await new Promise((resolve) => setTimeout(resolve, 1000 * failures));
      }
    }
    return started.upload_id;
  };

  const importClick = async () => {
    const tableModes = getTableModes();
    const selected = Object.keys(tableModes);
    if (selected.length === 0) {
      NotificationManager.error('Please select structure or data for at least one table');
      return;
    }
    const file = importFile.files && importFile.files[0] ? importFile.files[0] : null;
    if (!file) {
      NotificationManager.error('Please choose a backup file');
      return;
    }
    if (!confirmInput.checked) {
      NotificationManager.error('Please confirm overwrite/import operation');
      return;
    }

    importBtn.disabled = true;
    setProgress(5, 'Uploading backup file...');

    const formData = new FormData();
    formData.append('scope', importScope.value);
    formData.append('format', importFormat.value);
    formData.append('overwrite', overwriteInput.checked ? '1' : '0');
    formData.append('confirm_overwrite', confirmInput.checked ? '1' : '0');
    formData.append('tables', JSON.stringify(selected));
    formData.append('table_modes', JSON.stringify(tableModes));

    try {
      formData.append('upload_id', await uploadBackupFile(file));
      setProgress(55, 'Importing backup file...');
      // The upload may have outlived the token it started with.
      await window.SecurityManager?.refreshCSRFToken?.();
      const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
      const response = await fetch('../api/index/database/import', {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          ...(csrfToken ? {'X-CSRF-Token': csrfToken} : {})
        }
      });
      const payload = await response.json();
      if (!response.ok || !payload || payload.success !== true) {
        throw new Error(payload?.message || 'Import failed');
      }

      setProgress(100, 'Import completed');
      NotificationManager.success(payload.message || 'Import completed successfully');
      if (window.ApiComponent && tableApiContainer) {
        ApiComponent.refresh(tableApiContainer);
      }
    } catch (error) {
      setProgress(0, 'Import failed');
      NotificationManager.error(extractApiErrorMessage(error, 'Import failed'));
    } finally {
      importBtn.disabled = false;
    }
  };

  const selectAllChange = () => {
    const checked = !!selectAll.checked;
    root.querySelectorAll('.db-row-checkbox').forEach((checkbox) => {
      checkbox.checked = checked;
      setRowStructureData(checkbox.getAttribute('data-table') || '', checked);
    });
  };

  const selectAllStructureChange = () => {
    const checked = !!selectAllStructure?.checked;
    root.querySelectorAll('.db-structure-checkbox').forEach((checkbox) => {
      checkbox.checked = checked;
      syncRowCheckbox(checkbox.getAttribute('data-table') || '');
    });
  };

  const selectAllDataChange = () => {
    const checked = !!selectAllData?.checked;
    root.querySelectorAll('.db-data-checkbox').forEach((checkbox) => {
      checkbox.checked = checked;
      syncRowCheckbox(checkbox.getAttribute('data-table') || '');
    });
  };

  const tableListChange = (event) => {
    const target = event.target;
    if (!(target instanceof HTMLInputElement) || target.type !== 'checkbox') {
      return;
    }
    const table = target.getAttribute('data-table') || '';
    if (table === '') {
      return;
    }
    if (target.classList.contains('db-row-checkbox')) {
      setRowStructureData(table, target.checked);
      return;
    }
    if (target.classList.contains('db-structure-checkbox') || target.classList.contains('db-data-checkbox')) {
      syncRowCheckbox(table);
    }
  };

  exportBtn.addEventListener('click', exportClick);
  importBtn.addEventListener('click', importClick);
  tableList.addEventListener('change', tableListChange);
  if (selectAll) {
    selectAll.addEventListener('change', selectAllChange);
  }
  if (selectAllStructure) {
    selectAllStructure.addEventListener('change', selectAllStructureChange);
  }
  if (selectAllData) {
    selectAllData.addEventListener('change', selectAllDataChange);
  }

  return () => {
    exportBtn.removeEventListener('click', exportClick);
    importBtn.removeEventListener('click', importClick);
    tableList.removeEventListener('change', tableListChange);
    if (selectAll) {
      selectAll.removeEventListener('change', selectAllChange);
    }
    if (selectAllStructure) {
      selectAllStructure.removeEventListener('change', selectAllStructureChange);
    }
    if (selectAllData) {
      selectAllData.removeEventListener('change', selectAllDataChange);
    }
  };
}

function bindDatabaseBackupTables(element, payload) {
  const root = element.closest('.content') || element;
  const tableList = root.querySelector('#db_table_list');
  const prefixEl = root.querySelector('#db_prefix');
  const progress = root.querySelector('#db_progress');
  const progressText = root.querySelector('#db_progress_text');

  if (!tableList || !prefixEl) {
    return;
  }

  const formatBytes = (bytes) => {
    const size = Number(bytes);
    if (!Number.isFinite(size) || size <= 0) {
      return '-';
    }
    const units = ['B', 'KB', 'MB', 'GB', 'TB'];
    let value = size;
    let idx = 0;
    while (value >= 1024 && idx < units.length - 1) {
      value /= 1024;
      idx += 1;
    }
    return `${value.toFixed(idx === 0 ? 0 : 2)} ${units[idx]}`;
  };

  const data = payload?.data || payload || {};
  const tables = Array.isArray(data.tables) ? data.tables : [];

  prefixEl.textContent = data.table_prefix || data.prefix || '-';
  if (tables.length === 0) {
    tableList.innerHTML = '<tr><td colspan="6" class="center">No prefixed tables found</td></tr>';
  } else {
    tableList.innerHTML = tables.map((table) => {
      const tableName = Utils.string.escape(table.name || '');
      const rows = table.rows === null || typeof table.rows === 'undefined' ? '-' : Number(table.rows).toLocaleString();
      const size = table.size === null || typeof table.size === 'undefined' ? '-' : formatBytes(table.size);
      return `<tr>
        <td class="center"><input type="checkbox" class="db-row-checkbox" data-table="${tableName}" checked></td>
        <td>${tableName}</td>
        <td class="center"><input type="checkbox" class="db-structure-checkbox" data-table="${tableName}" checked></td>
        <td class="center"><input type="checkbox" class="db-data-checkbox" data-table="${tableName}" checked></td>
        <td class="center">${rows}</td>
        <td class="right">${size}</td>
      </tr>`;
    }).join('');
  }

  if (progress && progressText) {
    progress.value = 100;
    progressText.textContent = 'Table list loaded';
  }
}

window.initDatabaseBackupPage = initDatabaseBackupPage;
window.bindDatabaseBackupTables = bindDatabaseBackupTables;

function initAiTheme(element) {
  const $ = (selector) => element.querySelector(selector);
  const generateSection = $('#aitheme-generate-section');
  const unavailableMessage = $('#aitheme-unavailable-message');
  const previewSection = $('#aitheme-preview-section');
  const promptInput = $('#ai_theme_prompt');
  const baseSelect = $('#ai_base_theme');
  const includeHome = $('#ai_include_home_html');
  const positionField = $('#aitheme-position-field');
  const btnGenerate = $('#btn-generate');
  const btnRefine = $('#btn-refine');
  const btnSave = $('#btn-save-theme');
  const btnActivate = $('#btn-activate-theme');
  const btnHeroAi = $('#btn-hero-ai');
  const btnHeroRemove = $('#btn-hero-remove');
  const heroFile = $('#aitheme-hero-file');
  const genInfoEl = $('#aitheme-gen-info');
  const variantsField = $('#aitheme-variants-field');
  const variantsEl = $('#aitheme-variants');
  const palette = $('#aitheme-palette');
  const contrastEl = $('#aitheme-contrast');
  const fontHeading = $('#aitheme-font-heading');
  const fontBody = $('#aitheme-font-body');
  const cssPreview = $('#aitheme-css-preview');
  const layoutPreview = $('#aitheme-layout-preview');
  const layoutSummary = $('#aitheme-layout-summary');
  const layoutBlocks = $('#aitheme-layout-blocks');
  const heroField = $('#aitheme-hero-field');
  const heroWrap = $('#aitheme-hero');
  const heroImg = $('#aitheme-hero-img');
  const refineInput = $('#aitheme-refine');
  const previewName = $('#preview-name');
  const previewSlug = $('#preview-slug');
  const previewDesc = $('#preview-description');

  // คำขอที่เรียก AI ใช้เวลา 30-90 วินาที (หลายแบบส่งพร้อมกัน) เกินเวลา 30 วินาทีของ HttpClient
  // ให้เวลาเท่ากับที่ฝั่ง PHP ให้ (set_time_limit 300)
  const AI_TIMEOUT = 300000;
  // ตัวกรอง body ฝั่ง client (SecurityManager.sanitizeInput) ตัดข้อความเกิน 10,000 ตัวอักษรและลบ "on…="
  // กลางคำ — home.html (data-editor-container=), CSS และรูป hero แบบ base64 จึงเสีย
  // server ของ AI Theme ตรวจทุกค่าเอง (sanitizeHomeHtml, sanitizedDeclarations, decodeHeroImage)
  const RAW_BODY = {'X-Skip-Sanitize': 'true'};
  // ผลจาก generate: ธีมต้นแบบ หน้าแรก และแบบที่ AI สร้าง (variants)
  let state = null;
  let current = 0;
  let hero = null;
  let savedSlug = '';
  let aiEnabled = false;
  const listeners = [];
  const on = (target, type, handler) => {
    if (!target) return;
    target.addEventListener(type, handler);
    listeners.push([target, type, handler]);
  };
  const variant = () => state?.variants?.[current] || null;
  // ข้อมูลที่ API ส่งกลับ ซ้อนอยู่ได้หลายชั้นตามเส้นทางของ ApiService — หาชั้นที่มีคีย์ที่ต้องการ
  const payloadWith = (result, key) => {
    const candidates = [result?.data, result?.data?.data, result?.raw?.data, result?.raw];
    return candidates.find((item) => item && typeof item === 'object' && !Array.isArray(item) && item[key] !== undefined) || null;
  };

  const checkAiAvailability = async () => {
    try {
      const response = await ApiService.get('../api/index/settings/theme');
      const result = unwrapApiResponse(response);
      const settings = result.data?.data?.data || result.data?.data || result.data || {};
      aiEnabled = result.success && Number(settings.ai_enabled) === 1;
    } catch (error) {
      aiEnabled = false;
    }

    generateSection.hidden = !aiEnabled;
    unavailableMessage.hidden = aiEnabled;
    if (!aiEnabled) {
      previewSection.hidden = true;
    }
  };

  // ธีมที่ติดตั้งอยู่ ให้เลือกเป็นธีมต้นแบบ
  const loadBaseThemes = async () => {
    try {
      const result = unwrapApiResponse(await ApiService.get('../api/index/themes'));
      const themes = result.data?.themes || result.data?.data?.themes || [];
      themes.forEach((theme) => {
        if (!theme?.name) return;
        const option = document.createElement('option');
        option.value = theme.name;
        option.textContent = theme.label && theme.label !== theme.name ? `${theme.label} (${theme.name})` : theme.name;
        baseSelect.appendChild(option);
      });
    } catch (error) {
      // เลือกได้แค่ "ธีมที่ใช้อยู่" และ "ให้ AI เลือก"
    }
  };

  checkAiAvailability();
  loadBaseThemes();

  // ── Palette ────────────────────────────────────────────────────────────
  const renderPalette = (colors) => {
    palette.innerHTML = '';
    if (!colors || typeof colors !== 'object' || Array.isArray(colors)) {
      return;
    }
    const labels = {
      primary: 'Primary', primary_hover: 'Primary Hover',
      secondary: 'Secondary', accent: 'Accent',
      background: 'Background', surface: 'Surface',
      text: 'Text', text_secondary: 'Text 2nd', border: 'Border'
    };
    Object.keys(colors).forEach((key) => {
      const hex = String(colors[key] || '');
      if (!/^#[0-9a-f]{3,8}$/i.test(hex)) return;
      const swatch = document.createElement('div');
      swatch.className = 'aitheme-swatch';
      const color = document.createElement('div');
      color.className = 'aitheme-swatch__color';
      color.style.background = hex;
      const label = document.createElement('span');
      label.className = 'aitheme-swatch__label';
      label.textContent = Now.translate(labels[key] || key);
      const value = document.createElement('span');
      value.className = 'aitheme-swatch__hex';
      value.textContent = hex;
      swatch.append(color, label, value);
      palette.appendChild(swatch);
    });
  };

  // ── Contrast report (WCAG AA) ──────────────────────────────────────────
  const renderContrast = (report) => {
    contrastEl.innerHTML = '';
    const items = Array.isArray(report) ? report : [];
    if (!items.length) {
      contrastEl.hidden = true;
      return;
    }
    const issues = items.filter((item) => item.status !== 'pass');
    const summary = document.createElement('p');
    summary.className = issues.length ? 'icon-warning' : 'icon-valid';
    summary.textContent = issues.length
      ? Now.translate('Text colors checked against WCAG AA: {count} item(s) adjusted or to review', {count: issues.length})
      : Now.translate('All text colors pass WCAG AA contrast');
    contrastEl.appendChild(summary);
    if (issues.length) {
      const list = document.createElement('ul');
      issues.forEach((item) => {
        const li = document.createElement('li');
        li.className = item.status === 'fixed' ? 'aitheme-contrast--fixed' : 'aitheme-contrast--warn';
        const text = item.status === 'fixed'
          ? Now.translate('{label}: changed {from} to {to} ({ratio}:1)', {label: Now.translate(item.label), from: item.from, to: item.to, ratio: item.ratio})
          : Now.translate('{label}: {ratio}:1 is below {minimum}:1 — consider another color', {label: Now.translate(item.label), ratio: item.ratio, minimum: item.minimum});
        li.textContent = text;
        list.appendChild(li);
      });
      contrastEl.appendChild(list);
    }
    contrastEl.hidden = false;
  };

  // ── Fonts ──────────────────────────────────────────────────────────────
  // ตัวเลือก "ค่าเดิมของธีม" บอกฟอนต์ของธีมต้นแบบของแบบที่เลือก (แต่ละแบบอาจมีต้นแบบต่างกัน)
  const fillFontOptions = () => {
    const options = Array.isArray(state?.font_options) ? state.font_options : [];
    const baseFont = variant()?.base_font || '';
    [fontHeading, fontBody].forEach((select) => {
      select.innerHTML = '';
      const keep = document.createElement('option');
      keep.value = '';
      keep.textContent = baseFont
        ? Now.translate('Theme default ({font})', {font: baseFont})
        : Now.translate('Theme default');
      select.appendChild(keep);
      options.forEach((font) => {
        const option = document.createElement('option');
        option.value = font.name;
        option.textContent = font.name;
        select.appendChild(option);
      });
    });
  };

  const handleFontChange = () => {
    const v = variant();
    if (!v) return;
    const heading = fontHeading.value || fontBody.value;
    const body = fontBody.value || fontHeading.value;
    v.fonts = heading ? {heading, body} : null;
    renderVariants();
  };

  // ── Variant cards ──────────────────────────────────────────────────────
  const mockupUrl = (svg) => 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg || '');

  // การ์ดของแต่ละแบบ: คลิกภาพ = เลือกแบบนี้, ปุ่ม "ดูตัวอย่าง" = เปิดหน้าแรกจริงใน modal
  const renderVariants = () => {
    const variants = state?.variants || [];
    variantsEl.innerHTML = '';
    variantsField.hidden = variants.length === 0;
    variants.forEach((item, index) => {
      const card = document.createElement('div');
      card.className = 'aitheme-variant';
      card.classList.toggle('aitheme-variant--selected', index === current);
      const select = document.createElement('button');
      select.type = 'button';
      select.className = 'aitheme-variant__select';
      select.setAttribute('aria-pressed', index === current ? 'true' : 'false');
      const img = document.createElement('img');
      img.src = mockupUrl(item.mockup);
      img.alt = '';
      const name = document.createElement('span');
      name.className = 'aitheme-variant__name';
      name.textContent = item.theme_json?.name || '';
      const meta = document.createElement('span');
      meta.className = 'aitheme-variant__meta';
      const fonts = item.fonts
        ? (item.fonts.heading === item.fonts.body ? item.fonts.heading : `${item.fonts.heading} / ${item.fonts.body}`)
        : Now.translate('Theme default');
      meta.textContent = [item.direction ? Now.translate(item.direction) : '', item.base_theme_label || item.base_theme, fonts].filter(Boolean).join('  ·  ');
      select.append(img, name, meta);
      select.addEventListener('click', () => selectVariant(index));
      const preview = document.createElement('button');
      preview.type = 'button';
      preview.className = 'btn btn-secondary outline small icon-preview';
      preview.textContent = Now.translate('Preview homepage');
      preview.addEventListener('click', () => handlePreview(index, preview));
      card.append(select, preview);
      variantsEl.appendChild(card);
    });
  };

  const selectVariant = (index) => {
    current = index;
    savedSlug = '';
    btnActivate.hidden = true;
    renderDesign();
  };

  // ── Layout preview: turn generated home.html into a readable block outline ──
  const renderLayoutPreview = (homeHtml) => {
    if (!layoutPreview) return;
    if (!homeHtml || typeof homeHtml !== 'string' || !homeHtml.trim()) {
      layoutPreview.hidden = true;
      return;
    }

    try {
      const doc = new DOMParser().parseFromString(homeHtml, 'text/html');

      // Detect column layout from the wrapper class used inside .homepage
      const layoutLabels = {
        'three-columns': Now.translate('3 columns (left sidebar + content + right sidebar)'),
        'sidebar-left': Now.translate('2 columns (sidebar left + content)'),
        'sidebar-right': Now.translate('2 columns (content + sidebar right)')
      };
      let layoutText = Now.translate('Single column (no sidebar)');
      for (const cls of Object.keys(layoutLabels)) {
        if (doc.querySelector('.' + cls)) {layoutText = layoutLabels[cls]; break;}
      }

      // home.html เป็นเทมเพลตธรรมดา: บล็อกคือ <section> ชั้นนอกสุด หรือ element
      // ที่ครอบแมโคร {WIDGET_*}/{DETAIL} ที่ไม่ได้อยู่ใน <section>
      const macroPattern = /\{(?:WIDGET_[A-Z]+(?:[_\s][^{}]*)?|DETAIL|CONTENT)\}/g;
      const root = doc.body;
      const blocks = [];
      const addBlock = (el) => {
        if (el && el !== root && !blocks.includes(el)) {
          blocks.push(el);
        }
      };
      root.querySelectorAll('section').forEach((section) => {
        if (!section.parentElement.closest('section')) {
          addBlock(section);
        }
      });
      const walker = doc.createTreeWalker(root, NodeFilter.SHOW_TEXT);
      while (walker.nextNode()) {
        const node = walker.currentNode;
        macroPattern.lastIndex = 0;
        if (macroPattern.test(node.nodeValue) && node.parentElement && !node.parentElement.closest('section')) {
          addBlock(node.parentElement);
        }
      }
      // เรียงตามลำดับในเอกสาร
      blocks.sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1));

      // จัดกลุ่มบล็อกตามคอลัมน์: sidebar (aside), เนื้อหาหลัก หรือเต็มความกว้าง (hero/slideshow)
      const asides = Array.from(root.querySelectorAll('aside, .home-sidebar')).filter((el) => !el.parentElement.closest('aside, .home-sidebar'));
      const isThreeColumns = !!doc.querySelector('.three-columns') && asides.length > 1;
      const groups = new Map();
      const groupOf = (block) => {
        const aside = block.closest('aside, .home-sidebar');
        if (aside) {
          const index = asides.indexOf(aside);
          if (isThreeColumns) {
            return index === 0 ? Now.translate('Left sidebar') : Now.translate('Right sidebar');
          }
          return Now.translate('Sidebar');
        }
        if (block.closest('.home-content, .content')) {
          return Now.translate('Main content');
        }
        return Now.translate('Full Width');
      };
      const cleanText = (text) => String(text || '')
        .replace(/\{LNG_([^}]+)\}/g, (m, key) => Now.translate(key))
        .replace(/\s+/g, ' ')
        .trim();

      blocks.forEach((block) => {
        const name = groupOf(block);
        if (!groups.has(name)) {
          groups.set(name, []);
        }
        const heading = block.querySelector('h1, h2, h3');
        const label = heading ? cleanText(heading.textContent) : '';
        const macros = (block.textContent.match(macroPattern) || []).map((m) => m.replace(/\s+/g, ' '));
        const type = macros.length ? macros.join(', ') : (block.classList[0] || block.tagName.toLowerCase());
        groups.get(name).push(label ? `${label}  ·  ${type}` : type);
      });

      layoutBlocks.innerHTML = '';
      groups.forEach((items, name) => {
        const col = document.createElement('div');
        col.className = 'aitheme-layout-col';
        const head = document.createElement('div');
        head.className = 'aitheme-layout-col__head';
        head.textContent = name;
        col.appendChild(head);

        const ul = document.createElement('ul');
        items.forEach((text) => {
          const li = document.createElement('li');
          li.textContent = text;
          ul.appendChild(li);
        });
        col.appendChild(ul);
        layoutBlocks.appendChild(col);
      });

      layoutSummary.textContent = `${layoutText}  ·  ${blocks.length} ${Now.translate('Blocks')}`;
      layoutPreview.hidden = false;
    } catch (e) {
      layoutPreview.hidden = true;
    }
  };

  // ── Selected design ────────────────────────────────────────────────────
  // แต่ละแบบมีธีมต้นแบบ หน้าแรก และฟอนต์เดิมของตัวเอง — ทุกส่วนด้านล่างตามแบบที่เลือก
  const hasHero = (v) => /class="hero"/.test(v?.home_html || '');

  const renderDesign = () => {
    const v = variant();
    if (!v) return;
    const tj = v.theme_json || {};
    previewName.value = tj.name || '';
    previewDesc.value = tj.description || '';
    previewSlug.value = v.slug || '';
    renderPalette(tj.colors || {});
    renderContrast(v.contrast);
    fillFontOptions();
    fontHeading.value = v.fonts?.heading || '';
    fontBody.value = v.fonts?.body || '';
    cssPreview.textContent = v.css || '';
    renderInfo();
    renderLayoutPreview(v.home_html || '');
    heroField.hidden = !hasHero(v);
    renderVariants();
  };

  const renderInfo = () => {
    const v = variant();
    const parts = [];
    if (v?.base_theme_label || v?.base_theme) {
      parts.push(Now.translate('Based on {theme}', {theme: v.base_theme_label || v.base_theme}) + (v.base_reason ? ` — ${v.base_reason}` : ''));
    }
    if (Array.isArray(state.logo_colors) && state.logo_colors.length) {
      parts.push(Now.translate('Logo colors') + ': ' + state.logo_colors.join(', '));
    }
    if (v?.layout) {
      parts.push(v.layout.source === 'default'
        ? Now.translate('Homepage arranged with the standard plan (AI plan unusable)')
        : Now.translate('Homepage layout generated'));
    }
    if (state.model) {
      parts.push(`${state.model}  ·  ${state.tokens || 0} tokens`);
    }
    genInfoEl.textContent = parts.join('  ·  ');
    genInfoEl.hidden = parts.length === 0;
  };

  const renderAll = () => {
    renderHero();
    renderDesign();
  };

  // ── Hero image ─────────────────────────────────────────────────────────
  const renderHero = () => {
    heroWrap.hidden = !hero;
    btnHeroRemove.hidden = !hero;
    heroImg.src = hero ? `data:${hero.mime};base64,${hero.data}` : '';
  };

  const handleHeroAi = async () => {
    if (!state) return;
    setBusyButton(btnHeroAi, Now.translate('Generating…'), true);
    try {
      const prompt = `Wide website hero background photo for: ${state.prompt}. No text, no letters, no logos. Calm and uncluttered so a white headline stays readable on top.`;
      const result = unwrapApiResponse(await ApiService.post('../api/index/aiwriter/image', {prompt, size: '1536x1024'}, {timeout: AI_TIMEOUT, headers: RAW_BODY}));
      const image = payloadWith(result, 'images')?.images?.[0];
      if (!result.success || !image?.b64_json) {
        NotificationManager.error(result.message || Now.translate('AI image generation failed.'));
        return;
      }
      hero = {data: image.b64_json, mime: image.mime_type || 'image/png'};
      renderHero();
    } catch (err) {
      NotificationManager.error(extractApiErrorMessage(err, Now.translate('AI image generation failed.')));
    } finally {
      setBusyButton(btnHeroAi, '', false);
    }
  };

  const handleHeroFile = () => {
    const file = heroFile.files?.[0];
    heroFile.value = '';
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 4 * 1024 * 1024) {
      NotificationManager.error(Now.translate('Hero image must be a JPEG, PNG or WebP picture up to 4 MB'));
      return;
    }
    const reader = new FileReader();
    reader.onload = () => {
      const data = String(reader.result || '');
      hero = {data: data.slice(data.indexOf(',') + 1), mime: file.type};
      renderHero();
    };
    reader.readAsDataURL(file);
  };

  const handleHeroRemove = () => {
    hero = null;
    renderHero();
  };

  // ── Generate ────────────────────────────────────────────────────────────
  const handleGenerate = async () => {
    if (!aiEnabled) return;

    const prompt = (promptInput.value || '').trim();
    if (!prompt) {
      NotificationManager.error(Now.translate('Please enter a theme description.'));
      return;
    }

    setBusyButton(btnGenerate, Now.translate('{LNG_Generating}…'), true);

    try {
      const response = await ApiService.post('../api/index/aitheme/generate', {
        prompt,
        color_scheme: $('#ai_color_scheme').value,
        name: ($('#ai_theme_name').value || '').trim(),
        base_theme: baseSelect.value,
        variants: Number($('#ai_variants').value) || 1,
        use_logo_colors: $('#ai_use_logo_colors').checked,
        include_home_html: includeHome.checked,
        sidebar_position: $('#ai_sidebar_position').value
      }, {timeout: AI_TIMEOUT, headers: RAW_BODY});
      const result = unwrapApiResponse(response);

      if (!result.success) {
        NotificationManager.error(result.data?.message || result.message || Now.translate('Generation failed.'));
        return;
      }
      const data = payloadWith(result, 'variants');
      if (!data || !Array.isArray(data.variants) || !data.variants.length) {
        NotificationManager.error(Now.translate('Theme generator response is missing data.'));
        return;
      }

      state = {...data, prompt};
      current = 0;
      hero = null;
      savedSlug = '';
      btnActivate.hidden = true;
      renderAll();
      previewSection.hidden = false;
      previewSection.scrollIntoView({behavior: 'smooth', block: 'start'});
      NotificationManager.success(result.message || Now.translate('Theme generated! Review and save below.'));
    } catch (err) {
      NotificationManager.error(extractApiErrorMessage(err, Now.translate('Generation failed.')));
    } finally {
      setBusyButton(btnGenerate, '', false);
    }
  };

  // ── Refine ──────────────────────────────────────────────────────────────
  const handleRefine = async () => {
    const v = variant();
    const instruction = (refineInput.value || '').trim();
    if (!v) return;
    if (!instruction) {
      NotificationManager.error(Now.translate('Describe what should change.'));
      refineInput.focus();
      return;
    }
    setBusyButton(btnRefine, Now.translate('Adjusting…'), true);
    try {
      const result = unwrapApiResponse(await ApiService.post('../api/index/aitheme/refine', {
        instruction,
        base_theme: v.base_theme,
        theme_json: {...v.theme_json, name: previewName.value.trim() || v.theme_json?.name, description: previewDesc.value.trim() || v.theme_json?.description},
        css: v.css,
        fonts: v.fonts,
        home_html: v.home_html || ''
      }, {timeout: AI_TIMEOUT, headers: RAW_BODY}));
      const data = payloadWith(result, 'variant');
      if (!result.success || !data?.variant) {
        NotificationManager.error(result.message || Now.translate('Generation failed.'));
        return;
      }
      // ธีมต้นแบบ หน้าแรก และทิศทางของแบบเดิมคงไว้ เปลี่ยนเฉพาะสี ฟอนต์ และภาพจำลอง
      state.variants[current] = {...v, ...data.variant, slug: previewSlug.value.trim() || v.slug};
      state.tokens = (state.tokens || 0) + (data.tokens || 0);
      savedSlug = '';
      btnActivate.hidden = true;
      refineInput.value = '';
      renderInfo();
      renderDesign();
      NotificationManager.success(Now.translate('Design adjusted. Preview it again to see the change.'));
    } catch (err) {
      NotificationManager.error(extractApiErrorMessage(err, Now.translate('Generation failed.')));
    } finally {
      setBusyButton(btnRefine, '', false);
    }
  };

  // ข้อมูลของแบบที่เลือก สำหรับ preview/save
  const designPayload = () => {
    const v = variant();
    return {
      base_theme: v.base_theme,
      theme_json: {
        ...v.theme_json,
        name: previewName.value.trim() || v.theme_json?.name || '',
        description: previewDesc.value.trim() || v.theme_json?.description || ''
      },
      css: v.css,
      fonts: v.fonts,
      home_html: v.home_html || '',
      hero_image: hero && hasHero(v) ? {data: hero.data, mime: hero.mime} : null,
      prompt: state.prompt || ''
    };
  };

  // ── Live preview (modal) ────────────────────────────────────────────────
  let previewModal = null;

  const openPreviewModal = (url, title) => {
    if (previewModal) {
      previewModal.destroy();
    }
    const wrap = document.createElement('div');
    wrap.className = 'aitheme-preview';
    const bar = document.createElement('div');
    bar.className = 'aitheme-preview__bar';
    const sizes = document.createElement('div');
    sizes.className = 'aitheme-actions';
    const iframe = document.createElement('iframe');
    iframe.title = Now.translate('Homepage preview');
    iframe.src = url;
    // ดูตามขนาดจอ: เปลี่ยนความกว้างของ iframe ให้ media query ของธีมทำงานจริง
    [['100%', 'Desktop', 'icon-desktop'], ['820px', 'Tablet', 'icon-tablet'], ['390px', 'Mobile', 'icon-mobile']].forEach(([width, label, icon], index) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = `btn small ${icon} ${index === 0 ? 'btn-primary' : 'btn-secondary outline'}`;
      button.textContent = Now.translate(label);
      button.addEventListener('click', () => {
        iframe.style.width = width;
        sizes.querySelectorAll('button').forEach((b) => {
          b.classList.toggle('btn-primary', b === button);
          b.classList.toggle('btn-secondary', b !== button);
          b.classList.toggle('outline', b !== button);
        });
      });
      sizes.appendChild(button);
    });
    const open = document.createElement('a');
    open.className = 'btn btn-secondary outline small icon-website';
    open.href = url;
    open.target = '_blank';
    open.rel = 'noopener';
    open.textContent = Now.translate('Open in a new tab');
    bar.append(sizes, open);
    const frameWrap = document.createElement('div');
    frameWrap.className = 'aitheme-preview__frame';
    frameWrap.appendChild(iframe);
    wrap.append(bar, frameWrap);

    previewModal = new Modal({
      title,
      titleClass: 'icon-preview',
      className: 'aitheme-preview-modal',
      onHidden() {
        this.destroy();
        previewModal = null;
      }
    });
    previewModal.setContent(wrap);
    previewModal.show();
  };

  const handlePreview = async (index, button) => {
    if (index !== current) {
      selectVariant(index);
      // การ์ดถูกสร้างใหม่ — ใช้ปุ่มของการ์ดที่เพิ่งสร้าง
      button = variantsEl.querySelectorAll('.aitheme-variant')[index]?.querySelector('.btn') || button;
    }
    if (!variant()) return;
    setBusyButton(button, Now.translate('Preparing…'), true);
    try {
      const result = unwrapApiResponse(await ApiService.post('../api/index/aitheme/preview', designPayload(), {headers: RAW_BODY}));
      const url = payloadWith(result, 'url')?.url;
      if (!result.success || !url) {
        NotificationManager.error(result.message || Now.translate('Preview failed.'));
        return;
      }
      openPreviewModal(url, previewName.value.trim() || variant().theme_json?.name || '');
    } catch (err) {
      NotificationManager.error(extractApiErrorMessage(err, Now.translate('Preview failed.')));
    } finally {
      setBusyButton(button, '', false);
    }
  };

  // ── Save ────────────────────────────────────────────────────────────────
  const handleSave = async () => {
    if (!variant()) return;
    const slug = previewSlug.value.trim().toLowerCase().replace(/[^a-z0-9-]/g, '-');
    if (!slug) {
      NotificationManager.error(Now.translate('Slug cannot be empty.'));
      return;
    }

    setBusyButton(btnSave, Now.translate('Saving…'), true);

    const isThemeExistsConflict = (message) => /Theme already exists/i.test(String(message || ''));
    const askOverwrite = () => confirm(Now.translate('Theme already exists. Overwrite AI token overrides in this theme?'));
    const saveTheme = async (overwrite = false) => {
      const response = await ApiService.post('../api/index/aitheme/save', {...designPayload(), slug, overwrite}, {headers: RAW_BODY});
      return unwrapApiResponse(response);
    };
    const saved = (result) => {
      savedSlug = slug;
      btnActivate.hidden = false;
      NotificationManager.show({
        type: 'success',
        title: payloadWith(result, 'overwritten')?.overwritten ? Now.translate('Theme updated') : Now.translate('Theme saved'),
        message: `"${slug}" ${Now.translate('is ready.')} <a href="#/themes">${Now.translate('Go to Themes →')}</a>`
      });
    };

    try {
      let result;
      try {
        result = await saveTheme(false);
      } catch (err) {
        const message = extractApiErrorMessage(err, Now.translate('Save failed.'));
        if (!isThemeExistsConflict(message)) throw err;
        result = {success: false, message};
      }
      if (!result.success && isThemeExistsConflict(result.message) && askOverwrite()) {
        result = await saveTheme(true);
      }
      if (result.success) {
        saved(result);
      } else if (!isThemeExistsConflict(result.message)) {
        NotificationManager.error(result.message || Now.translate('Save failed.'));
      }
    } catch (err) {
      NotificationManager.error(extractApiErrorMessage(err, Now.translate('Save failed.')));
    } finally {
      setBusyButton(btnSave, '', false);
    }
  };

  // ── Activate the saved theme ────────────────────────────────────────────
  const handleActivate = async () => {
    if (!savedSlug) return;
    setBusyButton(btnActivate, Now.translate('{LNG_Activating}...'), true);
    try {
      await httpAction.post('../api/index/themes/select', {theme: savedSlug});
    } catch (error) {
      NotificationManager.error(error.message || Now.translate('Could not activate theme'));
      setBusyButton(btnActivate, '', false);
    }
  };

  const handlePreset = (e) => {
    const preset = e.target.closest('[data-preset]');
    if (!preset) return;
    promptInput.value = preset.title || '';
    promptInput.focus();
  };

  const handlePromptKeydown = (e) => {
    if (e.ctrlKey && e.key === 'Enter') handleGenerate();
  };

  const handleIncludeHome = () => {
    positionField.hidden = !includeHome.checked;
  };

  on(btnGenerate, 'click', handleGenerate);
  on(btnRefine, 'click', handleRefine);
  on(btnSave, 'click', handleSave);
  on(btnActivate, 'click', handleActivate);
  on(btnHeroAi, 'click', handleHeroAi);
  on(btnHeroRemove, 'click', handleHeroRemove);
  on(heroFile, 'change', handleHeroFile);
  on(fontHeading, 'change', handleFontChange);
  on(fontBody, 'change', handleFontChange);
  on($('#aitheme-presets'), 'click', handlePreset);
  on(promptInput, 'keydown', handlePromptKeydown);
  on(includeHome, 'change', handleIncludeHome);
  on(refineInput, 'keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      handleRefine();
    }
  });
  handleIncludeHome();

  return () => {
    listeners.forEach(([target, type, handler]) => target.removeEventListener(type, handler));
    if (previewModal) {
      previewModal.destroy();
      previewModal = null;
    }
  };
}

/**
 * นำเข้าธีมจาก GCMS Theme Builder (settings/themeimport.html · api/index/themeimport/*)
 * ตรวจแพ็กเกจ (dry-run) → ติดตั้ง → ยกเลิกการติดตั้งได้จากประวัติ
 */
function initThemeImport(element) {
  const $ = (selector) => element.querySelector(selector);
  const T = (text, params) => (window.Now?.translate ? Now.translate(text, params || {}) : text);
  // {key, params} from the server (a param can be another {key, params}) → text in the current language
  const msg = (item) => {
    if (item == null) return '';
    if (typeof item === 'string') return T(item);
    const params = {};
    for (const [k, v] of Object.entries(item.params || {})) params[k] = v && typeof v === 'object' && 'key' in v ? msg(v) : v;
    return T(item.key, params);
  };
  const fileSize = (bytes) => (window.Utils?.number?.fileSize ? Utils.number.fileSize(bytes) : `${bytes} B`);
  const confirmBox = (text) => (window.DialogManager?.confirm ? DialogManager.confirm(text) : Promise.resolve(window.confirm(T(text))));
  const fileInput = $('#ti-file');
  const fileHint = $('#result_ti-file');
  const fileInfo = $('#ti-file-info');
  const btnCheck = $('#ti-check');
  const result = $('#ti-result');
  const statusEl = $('#ti-status');
  const planEl = $('#ti-plan');
  const modulesEl = $('#ti-modules');
  const messagesEl = $('#ti-messages');
  const actions = $('#ti-actions');
  const activate = $('#ti-activate');
  const contentBox = $('#ti-content');
  const contentMode = $('#ti-content-mode');
  const btnInstall = $('#ti-install');
  const doneEl = $('#ti-done');
  const historyEl = $('#ti-history');
  let token = null;
  // last data from the server, so a language change only renders again
  let lastPlan = null;
  let lastHistory = null;
  let lastDone = null;
  const listeners = [];
  const on = (target, type, handler) => {
    if (!target) return;
    target.addEventListener(type, handler);
    listeners.push([target, type, handler]);
  };
  const el = (tag, attrs = {}, ...children) => {
    const node = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (k === 'text') node.textContent = v;
      else node.setAttribute(k, v);
    }
    for (const c of children) if (c != null) node.append(c);
    return node;
  };
  // icon-* is inline-flex: put it on an inner span so a callout keeps its own line
  const callout = (type, icon, ...children) => el('aside', {class: type}, el('span', {class: icon}), ' ', ...children);
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const call = async (path, {method = 'GET', body = null} = {}) => {
    if (method !== 'GET') await window.SecurityManager?.refreshCSRFToken?.();
    const response = await fetch(`../api/index/themeimport/${path}`, {
      method,
      body,
      credentials: 'same-origin',
      headers: {Accept: 'application/json', ...(method !== 'GET' && csrf() ? {'X-CSRF-Token': csrf()} : {})}
    });
    let payload = null;
    try {
      payload = await response.json();
    } catch (e) {
      payload = null;
    }
    if (!response.ok || !payload || payload.success !== true) {
      const error = new Error(payload?.message || `HTTP ${response.status}`);
      error.payload = payload;
      error.status = response.status;
      throw error;
    }
    return payload.data || {};
  };
  // the error text of a failed call, in the current language ({key, params} for theme import errors)
  const errorText = (e) => msg(e.payload?.message ? {key: e.payload.message, params: e.payload.params} : e.message);
  // ส่งไฟล์เป็นช่วงตามขนาดที่เว็บรับได้ (upload_max_filesize บน hosting มักเป็น 2M) แล้วให้ server ตรวจ
  const uploadPackage = async (file) => {
    const started = await call('upload', {method: 'POST', body: new FormData()});
    let size = started.chunk_size || 1048576;
    let offset = 0;
    let failures = 0;
    while (offset < file.size) {
      const piece = new FormData();
      piece.append('upload_id', started.upload_id);
      piece.append('offset', String(offset));
      piece.append('chunk', file.slice(offset, offset + size), 'chunk');
      try {
        offset = (await call('upload', {method: 'POST', body: piece})).received;
        failures = 0;
        if (btnCheck) btnCheck.textContent = `${T('Uploading')} ${Math.round((offset / file.size) * 100)}%`;
      } catch (e) {
        if (e.status === 413 && size > 65536 && !e.payload?.message?.includes('too large')) {
          size = Math.floor(size / 2);
          continue;
        }
        // connection dropped: send again, the server answers with what it already has
        if (e.payload || ++failures > 5) throw e;
        await new Promise((resolve) => setTimeout(resolve, 1000 * failures));
      }
    }
    const finish = new FormData();
    finish.append('upload_id', started.upload_id);
    finish.append('finish', '1');
    return call('upload', {method: 'POST', body: finish});
  };
  const busy = (button, state) => {
    if (!button) return;
    button.disabled = state;
    button.classList.toggle('loading', state);
  };

  const MODULE_STATUS = {
    exists: ['Already on this site', 'success', 'icon-valid'],
    create: ['Will be created (content import)', 'info', 'icon-plus'],
    rename: ['Name used by another module type', 'warning', 'icon-warning'],
    missing_owner: ['Module type not installed — the block stays empty', 'error', 'icon-invalid']
  };
  // module type (owner) → the name the admin menu uses
  const OWNER_LABEL = {
    index: 'Web pages',
    document: 'Document',
    board: 'Board',
    gallery: 'Gallery',
    download: 'Download',
    edocument: 'E-Document',
    event: 'Event Calendar',
    personnel: 'Personnel',
    video: 'Video',
    portfolio: 'Portfolio',
    product: 'Product'
  };
  const ownerLabel = (owner) => T(OWNER_LABEL[owner] || (window.Utils?.string?.humanize ? Utils.string.humanize(owner) : owner));
  const THEME_STATE = {
    new: 'New theme',
    update: 'Update of a theme installed from this design',
    conflict: 'Cannot install'
  };
  const dateText = (value, format = 'D MMM YYYY HH:mm') => (value ? Utils.date.format(value, format) : '');

  // the selected file: size under the input, Check button only with a file
  const showFile = () => {
    const file = fileInput?.files?.[0];
    if (btnCheck) btnCheck.disabled = !file;
    if (fileInfo) {
      fileInfo.hidden = !file;
      fileInfo.textContent = file ? `${file.name} · ${fileSize(file.size)}` : '';
    }
    if (fileHint) fileHint.hidden = Boolean(file);
    return file;
  };

  const renderPlan = (data, keepChoices = false) => {
    lastPlan = data;
    result.hidden = false;
    statusEl.replaceChildren();
    planEl.replaceChildren();
    modulesEl.replaceChildren();
    messagesEl.replaceChildren();
    const plan = data.plan;
    statusEl.append(data.ok
      ? callout('success', 'icon-valid', T('Package verified'))
      : callout('error', 'icon-invalid', T('Package rejected')));
    planEl.hidden = !plan;
    if (plan) {
      const row = (label, value) => planEl.append(el('dt', {text: T(label)}), el('dd', {text: value}));
      row('Theme', `${plan.theme.name} (${plan.theme.slug}) v${plan.theme.version}`);
      row('Status', T(THEME_STATE[plan.theme.state] || plan.theme.state) + (plan.theme.message ? ` — ${msg(plan.theme.message)}` : ''));
      row('Base theme', plan.theme.base);
      row('Files', `${plan.theme.files} ${T('files')}` + (plan.theme.bytes ? ` · ${fileSize(plan.theme.bytes)}` : ''));
      if (plan.created_at) row('Package created', dateText(plan.created_at));
      row('Requires GCMS', plan.gcms_min);
      row('Active theme now', plan.current_skin);
      if (plan.widgets?.length) row('Widgets', plan.widgets.join(', '));
      if (plan.content) {
        row('Sample content', `${plan.content.modules} ${T('modules')} · ${plan.content.items} ${T('items')} · ${plan.content.menus} ${T('menus')} · ${plan.content.media} ${T('files')}`);
        if (plan.content.unsupported?.length) {
          messagesEl.append(callout('warning', 'icon-warning', `${T('Not imported in this version')}: ${plan.content.unsupported.join(', ')}`));
        }
      }
      if (plan.modules?.length) {
        const body = el('tbody');
        for (const m of plan.modules) {
          const [label, cls, icon] = MODULE_STATUS[m.status] || [m.status, 'info', 'icon-info'];
          body.append(el('tr', {},
            el('td', {}, el('code', {text: m.module}), m.topic ? el('span', {class: 'comment', text: ` ${m.topic}`}) : null),
            el('td', {text: ownerLabel(m.owner)}),
            el('td', {}, el('span', {class: `${cls} ${icon}`, text: ' ' + T(label)}))));
        }
        modulesEl.append(
          el('h3', {class: 'icon-modules', style: 'margin-top: var(--space-6, 1.5rem)', text: ' ' + T('Modules the theme uses')}),
          el('div', {class: 'tablebody'}, el('table', {class: 'fullwidth'},
            el('thead', {}, el('tr', {}, ...['Module', 'Type', 'Status'].map((h) => el('th', {text: T(h)})))),
            body))
        );
      }
    }
    for (const w of data.warnings || []) {
      messagesEl.append(callout('warning', 'icon-warning', msg(w)));
    }
    if (data.errors?.length) {
      const list = el('ul');
      for (const e of data.errors) list.append(el('li', {text: msg(e)}));
      messagesEl.append(el('aside', {class: 'error'}, el('strong', {class: 'icon-invalid', text: ` ${T('Problems found')} (${data.error_count})`}), list));
    }
    const canInstall = Boolean(data.ok && plan?.theme?.can_install);
    actions.hidden = !canInstall;
    if (!keepChoices) {
      if (contentBox) contentBox.hidden = !plan?.content?.importable;
      if (contentMode) contentMode.value = 'none';
      token = canInstall ? data.token : null;
    }
    if (btnInstall) btnInstall.disabled = !canInstall;
  };

  const renderDone = (log) => {
    lastDone = log;
    doneEl.hidden = !log;
    doneEl.replaceChildren();
    if (!log) return;
    doneEl.append(callout('success', 'icon-valid',
      el('strong', {text: T(log.activated ? 'Theme installed and activated' : 'Theme installed')}), ` ${log.slug} · `,
      el('a', {href: '#/themes', text: T('Choose Theme')}), ' · ',
      el('a', {href: '../', target: '_blank', rel: 'noopener', text: T('View website')})));
  };

  const renderHistory = (history) => {
    lastHistory = history;
    historyEl.replaceChildren();
    if (!history.length) {
      historyEl.append(el('p', {class: 'comment', text: T('No theme has been imported yet')}));
      return;
    }
    const table = el('table', {class: 'fullwidth'});
    table.append(el('thead', {}, el('tr', {}, ...['Date', 'Theme', 'Status', ''].map((h) => el('th', {text: T(h)})))));
    const body = el('tbody');
    for (const log of history) {
      const mode = log.content?.mode ? ` · ${T(log.content.mode === 'replace' ? 'content replaced' : 'content added')}` : '';
      const [cls, icon, label] = log.undone_at ? ['error', 'icon-undo', 'Undone'] : log.active ? ['success', 'icon-valid', 'Active'] : ['info', 'icon-template', 'Installed'];
      const state = el('td', {},
        el('span', {class: `${cls} ${icon}`, text: ' ' + T(label)}),
        log.undone_at ? null : el('span', {class: 'comment', text: (log.state === 'update' ? ` · ${T('updated')}` : '') + mode}));
      const cell = el('td', {class: 'right'});
      if (!log.undone_at) {
        cell.append(el('button', {type: 'button', class: 'btn btn-secondary outline small icon-undo', 'data-batch': log.batch, text: ' ' + T('Undo')}));
      }
      body.append(el('tr', {}, el('td', {text: dateText(log.created_at)}), el('td', {}, el('code', {text: log.slug}), ' ', el('span', {class: 'comment', text: log.package_id})), state, cell));
    }
    table.append(body);
    historyEl.append(table);
  };

  const loadHistory = async () => {
    try {
      const data = await call('history');
      renderHistory(data.history || []);
    } catch (e) {
      historyEl.replaceChildren(el('p', {class: 'message error', text: errorText(e)}));
    }
  };

  const check = async () => {
    const file = showFile();
    if (!file) {
      NotificationManager.error(T('Please choose a .gcmstheme file'));
      return;
    }
    const label = btnCheck?.textContent;
    busy(btnCheck, true);
    renderDone(null);
    try {
      renderPlan(await uploadPackage(file));
    } catch (e) {
      if (e.payload?.data?.plan || e.payload?.data?.errors) renderPlan(e.payload.data);
      NotificationManager.error(errorText(e));
    } finally {
      busy(btnCheck, false);
      if (btnCheck && label) btnCheck.textContent = label;
      showFile();
    }
  };

  // choosing a file checks it straight away; the button checks the same file again
  on(fileInput, 'change', () => {
    if (showFile()) check();
  });
  on(btnCheck, 'click', check);

  on(btnInstall, 'click', async () => {
    if (!token) return;
    const form = new FormData();
    form.append('token', token);
    form.append('activate', activate?.checked ? '1' : '0');
    const mode = contentBox && !contentBox.hidden ? contentMode?.value || 'none' : 'none';
    if (mode === 'replace' && !(await confirmBox('Replace the menus, text links, statistics and home page text of this site? You can undo it from the history.'))) return;
    form.append('content', mode);
    busy(btnInstall, true);
    try {
      const data = await call('install', {method: 'POST', body: form});
      NotificationManager.success(T(data.log?.activated ? 'Theme installed and activated' : 'Theme installed'));
      // start over: the package is used up, the form is ready for the next file
      token = null;
      lastPlan = null;
      actions.hidden = true;
      result.hidden = true;
      window.ElementManager?.getInstance?.('ti-file')?.clearFiles?.();
      if (fileInput) fileInput.value = '';
      showFile();
      renderDone(data.log || null);
      await loadHistory();
    } catch (e) {
      NotificationManager.error(errorText(e));
    } finally {
      busy(btnInstall, false);
      if (btnInstall) btnInstall.disabled = !token;
    }
  });

  on(historyEl, 'click', async (event) => {
    const btn = event.target.closest('[data-batch]');
    if (!btn) return;
    if (!(await confirmBox('Undo this import? The theme and the sample content it installed will be removed, including later edits to that content.'))) return;
    const form = new FormData();
    form.append('batch', btn.getAttribute('data-batch'));
    busy(btn, true);
    try {
      await call('undo', {method: 'POST', body: form});
      NotificationManager.success(T('Import undone'));
      renderDone(null);
      await loadHistory();
    } catch (e) {
      NotificationManager.error(errorText(e));
      busy(btn, false);
    }
  });

  // Enter in the form must not reload the page
  on($('#ti-form'), 'submit', (event) => event.preventDefault());

  // everything built here is rendered again in the new language from the data already loaded
  const offLocale = window.EventManager?.on?.('locale:changed', () => {
    if (lastPlan && !result.hidden) renderPlan(lastPlan, true);
    if (lastHistory) renderHistory(lastHistory);
    if (lastDone) renderDone(lastDone);
    showFile();
  });

  showFile();
  loadHistory();

  return () => {
    for (const [target, type, handler] of listeners) target.removeEventListener(type, handler);
    if (typeof offLocale === 'function') offLocale();
  };
}
