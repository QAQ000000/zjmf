<div class="mccert-verification" data-session="{{ $certifyId }}" data-type="{{ $type }}"
     data-consent-url="{{ url('/mccert/consent') }}" data-verify-url="{{ url('/mccert/verify') }}"
     data-csrf="{{ csrf_token() }}">
    <h4>人脸识别实名认证</h4>
    <p>核验会将自拍视频发送至阿里云活体检测服务，并将姓名、证件号码及检测照片发送至阿里云人脸比对服务。服务端仅在核验期间保存临时视频，处理结束后清理。</p>
    <label>
        <input class="mccert-consent" type="checkbox">
        我已阅读说明，并同意为本次实名认证处理上述信息。
    </label>
    <video class="mccert-preview" autoplay playsinline muted hidden></video>
    <button class="mccert-start" type="button" disabled>开始人脸核验</button>
    <p class="mccert-message" role="status" aria-live="polite"></p>
</div>
<script>
(function () {
    'use strict';
    var root = document.currentScript && document.currentScript.previousElementSibling;
    if (!root || !root.classList.contains('mccert-verification') || root.dataset.ready === '1') return;
    root.dataset.ready = '1';
    var consent = root.querySelector('.mccert-consent');
    var start = root.querySelector('.mccert-start');
    var preview = root.querySelector('.mccert-preview');
    var message = root.querySelector('.mccert-message');
    var busy = false;
    consent.addEventListener('change', function () { start.disabled = !consent.checked || busy; });
    start.addEventListener('click', async function () {
        if (!consent.checked || busy) return;
        if (!window.isSecureContext || !navigator.mediaDevices || !window.MediaRecorder) {
            message.textContent = '当前浏览器不支持安全摄像头录制，请使用支持 HTTPS 的浏览器重试。';
            return;
        }
        busy = true;
        start.disabled = true;
        message.textContent = '正在启动摄像头…';
        var stream;
        try {
            var consentResponse = await fetch(root.dataset.consentUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf},
                body: JSON.stringify({certify_id: root.dataset.session, type: root.dataset.type, consent: '1'})
            });
            var consentData = await consentResponse.json();
            if (!consentData || consentData.status !== 200) throw new Error((consentData && consentData.msg) || '授权记录失败');
            stream = await navigator.mediaDevices.getUserMedia({video: {facingMode: 'user'}, audio: false});
            preview.srcObject = stream;
            preview.hidden = false;
            var mime = ['video/webm;codecs=vp8', 'video/webm', 'video/mp4'].find(function (candidate) {
                return MediaRecorder.isTypeSupported(candidate);
            }) || '';
            var recorder = new MediaRecorder(stream, mime ? {mimeType: mime} : undefined);
            var chunks = [];
            recorder.ondataavailable = function (event) { if (event.data && event.data.size) chunks.push(event.data); };
            recorder.onstop = async function () {
                try {
                    stream.getTracks().forEach(function (track) { track.stop(); });
                    preview.srcObject = null;
                    preview.hidden = true;
                    var blob = new Blob(chunks, {type: recorder.mimeType || 'video/webm'});
                    if (!blob.size || blob.size > 8388608) throw new Error('自拍视频大小不符合要求，请重试。');
                    var form = new FormData();
                    form.append('certify_id', root.dataset.session);
                    form.append('type', root.dataset.type);
                    form.append('video', blob, blob.type.indexOf('mp4') >= 0 ? 'capture.mp4' : 'capture.webm');
                    message.textContent = '正在核验，请勿关闭页面…';
                    var response = await fetch(root.dataset.verifyUrl, {
                        method: 'POST', credentials: 'same-origin',
                        headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrf}, body: form
                    });
                    var data = await response.json();
                    message.textContent = (data && data.msg) || '核验未完成，请刷新后重试。';
                    if (data && (data.status === 200 || data.status === 400)) {
                        try { await fetch('/certifi_ping?type=Mccert', {credentials: 'same-origin', headers: {'Accept': 'application/json'}}); } catch (error) {}
                        window.setTimeout(function () { window.location.reload(); }, 1200);
                    }
                } catch (error) {
                    message.textContent = error && error.message ? error.message : '核验服务暂不可用，请稍后重试。';
                } finally {
                    if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
                    preview.srcObject = null;
                    preview.hidden = true;
                    busy = false;
                    start.disabled = !consent.checked;
                }
            };
            recorder.start();
            message.textContent = '请将面部保持在摄像头画面内，正在录制…';
            window.setTimeout(function () { if (recorder.state === 'recording') recorder.stop(); }, 8000);
        } catch (error) {
            if (stream) stream.getTracks().forEach(function (track) { track.stop(); });
            preview.srcObject = null;
            preview.hidden = true;
            message.textContent = error && error.message ? error.message : '摄像头或核验服务暂不可用。';
            busy = false;
            start.disabled = !consent.checked;
        }
    });
}());
</script>
