<!DOCTYPE html>
<html>
<head>

    <!--
    noVNC example: lightweight example using minimal UI and features

    This is a self-contained file which doesn't import WebUtil or external CSS.

    Copyright (C) 2012 Joel Martin
    Copyright (C) 2018 Samuel Mannehed for Cendio AB
    noVNC is licensed under the MPL 2.0 (see LICENSE.txt)
    This file is licensed under the 2-Clause BSD license (see LICENSE.txt).

    -->
    <title>noVNC</title>

    <meta charset="utf-8">

    <!-- Always force latest IE rendering engine (even in intranet) &
        Chrome Frame. Remove this if you use the .htaccess -->
    <meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1">
    <link href="{{ asset('vendor/noVNC/utils/bootstrap.min.css') }}" rel="stylesheet" type="text/css">
    <style type="text/css">
        body {
            margin: 0;
            background-color: dimgrey;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        html {
            height: 100%;
        }

        #top_bar {
            text-align: center;
            background-color: #6e84a3;
            color: white;
            font: bold 12px Helvetica;
            padding: 6px 5px 4px 5px;
            border-bottom: 1px outset;
        }
        #status {
            text-align: center;
        }
        #sendCtrlAltDelButton {
            position: fixed;
            top: 0px;
            right: 0px;
            border: 1px outset;
            padding: 5px 5px 4px 5px;
            cursor: pointer;
        }
        #retry { margin-left: 8px; color: #222; }
        #paste {
            position: fixed;
            top: 0px;
            right: 120px;
            border: none;
            padding: 5px 5px 4px 5px;
            cursor: pointer;
        }
        #pastePassword:disabled { opacity: .65; cursor: default; }
        #pastePassword{
            background: none;
            color: inherit;
            position: fixed;
            top: 0px;
            right: 170px;
            border: none;
            padding: 5px 5px 4px 5px;
            cursor: pointer;
        }
        #screen {
            flex: 1; /* fill remaining space */
            overflow: hidden;
        }

    </style>

    <!-- Promise polyfill for IE11 -->
    <script src="{{ asset('vendor/noVNC/vendor/promise.js') }}"></script>
    <script src="{{ asset('vendor/noVNC/utils/jquery.min.js') }}"></script>
    <script src="{{ asset('vendor/noVNC/utils/bootstrap.js') }}"></script>

    <!-- ES2015/ES6 modules polyfill -->
    <script type="module">
        window._noVNC_has_module_support = true;
    </script>
    <script>
        window.addEventListener("load", function() {
            var title = /&title=([^&]+)/.exec(location.href);
            if(title){
                document.title = title[1];
            }
            if (window._noVNC_has_module_support) return;
            const loader = document.createElement("script");
            loader.src = @js(asset('vendor/noVNC/vendor/browser-es-module-loader/dist').'/') + 
                "browser-es-module-loader.js";
            document.head.appendChild(loader);
        });

        document.onkeydown = function(e){
            e = window.event || e;
            var k = e.keyCode;
            //屏蔽ctrl+R，F5键，ctrl+F5键  F3键！验证
            if ((e.ctrlKey == true && k == 82) || (k == 116)
                    || (e.ctrlKey == true && k == 116)||k==114) {
                e.keyCode = 0;
                e.returnValue = false;
                e.cancelBubble = true;
                return false;
            }
        }

    </script>

    <!-- actual script modules -->
    <script type="module" crossorigin="anonymous">
        // RFB holds the API to connect and communicate with a VNC server
        import RFB from {!! \Illuminate\Support\Js::encode(asset('vendor/noVNC/core/rfb.js')) !!};

        const screen = document.getElementById('screen');
        const retry = document.getElementById('retry');
        const password = @js($password ?? '');
        const url = @js($url ?? '');
        let pasteTicket = @js($pasteTicket ?? '');
        let rfb;
        let connected = false;

        function status(text) {
            document.getElementById('status').textContent = text;
        }

        function connect() {
            connected = false;
            retry.hidden = true;
            status('正在连接…');
            let authFailed = false;
            try {
                rfb = new RFB(screen, url, { credentials: { password } });
            } catch {
                status('无法建立连接，请返回产品页重新打开控制台');
                retry.hidden = false;
                return;
            }
            const current = rfb;
            // The bundled client retries the same failed handshake five times by default.
            current.retry = 0;
            const timer = setTimeout(() => {
                if (connected || current !== rfb) return;
                rfb = null;
                current.disconnect();
                status('连接超时，请检查网络或重新打开控制台');
                retry.hidden = false;
            }, 30000);
            current.addEventListener('connect', () => {
                if (rfb !== current) return;
                clearTimeout(timer);
                connected = true;
                status('已连接');
            });
            current.addEventListener('securityfailure', () => {
                authFailed = true;
            });
            current.addEventListener('disconnect', () => {
                clearTimeout(timer);
                if (rfb !== current) return;
                status(authFailed ? 'VNC 认证失败，请返回产品页重新打开控制台'
                    : connected ? '连接已断开' : '连接失败，请检查网络或重新打开控制台');
                connected = false;
                retry.hidden = false;
            });
            current.addEventListener('credentialsrequired', () => {
                if (rfb !== current) return;
                authFailed = true;
                current.disconnect();
            });
            const params = new URLSearchParams(document.location.search);
            current.viewOnly = ['1', 'true'].includes(params.get('view_only'));
            current.scaleViewport = ['1', 'true'].includes(params.get('scale'));
        }

        retry.onclick = connect;
        document.getElementById('sendCtrlAltDelButton').onclick = () => {
            if (connected) rfb.sendCtrlAltDel();
        };
        connect();

        $('#paste').click(function(){
            if (!connected) return;
            const text = prompt('输入要发送到控制台的文本（不会发送回车键）');
            if (!text) return;
            rfb.focus();
            paste(rfb, text.split(''));
        });

        $('#pastePassword').click(async function(){
            if (!connected || !pasteTicket || this.disabled) return;
            const current = rfb;
            this.disabled = true;
            try {
                const response = await fetch(document.location.pathname + '/paste', {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                    headers: {'X-CSRF-TOKEN': @js(csrf_token()), 'Accept': 'application/json'},
                    body: new URLSearchParams({ticket: pasteTicket}),
                });
                const data = await response.json();
                if (!response.ok || !data.password) throw new Error();
                pasteTicket = data.ticket;
                this.disabled = !pasteTicket;
                if (connected && current === rfb) {
                    current.focus();
                    paste(current, data.password.split(''));
                }
            } catch {
                status('无法获取主机密码，请重新打开控制台');
            }
        });

        function paste(rfb, t) {
            if(!t || t.length == 0){
                return ;
            }
            var data = [];
            for (let letter of t) {
                data.push(letter);
            }
            var character = data.shift();
            var i = [];
            var code = character.charCodeAt();
            var needs_shift = "!@#$%^&*()_+{}:\"<>?~|".indexOf(character) !== -1
            var shift = '0xffe1'; 
            if (needs_shift) {
                rfb.sendKey(shift, '', 1);
            }
            rfb.sendKey(code, '', 1);
            rfb.sendKey(code, '', 0);
            if (needs_shift) {
                rfb.sendKey(shift, '', 0);
            }
            if (data.length > 0) {
                setTimeout(function(){
                    paste(rfb, data)
                }, 10);
            }
        }
    </script>
</head>

<body>
    <div id="top_bar">
        <span id="status">正在加载…</span>
        <button id="retry" type="button" hidden>重新连接</button>
        @if(!empty($pasteTicket))
        <button type="button" id="pastePassword">粘贴密码</button>
        @endif
        <div id="paste">剪切板</div>
        <div id="sendCtrlAltDelButton">Send CtrlAltDel</div>
    </div>
    <div id="screen">
        <!-- This is where the remote screen will appear -->
    </div>
</body>
</html>
