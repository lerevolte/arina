(function() {
    if (window.__chatbotWidgetLoaded) return;
    window.__chatbotWidgetLoaded = true;

    var config = {!! $config !!};

    // Создаём кнопку
    var btn = document.createElement('div');
    btn.id = 'chatbot-widget-btn';
    btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>';
    btn.style.cssText = 'position:fixed;bottom:24px;right:24px;width:60px;height:60px;border-radius:50%;background:' + config.primaryColor + ';display:flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,0.15);z-index:99999;transition:transform 0.2s;';
    btn.onmouseenter = function() { btn.style.transform = 'scale(1.1)'; };
    btn.onmouseleave = function() { btn.style.transform = 'scale(1)'; };

    // Создаём контейнер чата
    var chatBox = document.createElement('div');
    chatBox.id = 'chatbot-widget-box';
    chatBox.style.cssText = 'position:fixed;bottom:100px;right:24px;width:380px;height:520px;border-radius:16px;overflow:hidden;box-shadow:0 8px 32px rgba(0,0,0,0.15);z-index:99999;display:none;background:#fff;';

    var iframe = document.createElement('iframe');
    iframe.src = config.apiBase.replace('/api/chat/' + config.botUuid, '') + '/widget/' + config.botUuid + '/iframe';
    iframe.style.cssText = 'width:100%;height:100%;border:none;';
    iframe.setAttribute('allow', 'clipboard-write');

    chatBox.appendChild(iframe);
    document.body.appendChild(btn);
    document.body.appendChild(chatBox);

    var isOpen = false;
    btn.addEventListener('click', function() {
        isOpen = !isOpen;
        chatBox.style.display = isOpen ? 'block' : 'none';
        btn.innerHTML = isOpen
            ? '<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>'
            : '<svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>';
    });

    // Адаптивность для мобилок
    var mq = window.matchMedia('(max-width: 480px)');
    function handleMobile(e) {
        if (e.matches) {
            chatBox.style.width = '100%';
            chatBox.style.height = '100%';
            chatBox.style.bottom = '0';
            chatBox.style.right = '0';
            chatBox.style.borderRadius = '0';
        } else {
            chatBox.style.width = '380px';
            chatBox.style.height = '520px';
            chatBox.style.bottom = '100px';
            chatBox.style.right = '24px';
            chatBox.style.borderRadius = '16px';
        }
    }
    mq.addEventListener('change', handleMobile);
    handleMobile(mq);
})();