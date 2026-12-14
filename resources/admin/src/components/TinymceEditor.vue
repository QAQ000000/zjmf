<template>
<div class="tinymce">
  <textarea ref="target" aria-label="内容"></textarea>
</div>
</template>

<script>
export default function (module, exports, requireModule) {
  "use strict";

  const request = requireModule("a27e").a;
  const placeholderImage = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
  const variable = /\{[A-Z][A-Z0-9_]*\}/;

  function mailDocument(html) {
    const match = /^(\s*(?:<!doctype[^>]*>\s*)?(?:<html\b[^>]*>[\s\S]*?)?<body\b(?:"[^"]*"|'[^']*'|[^'">])*?>)([\s\S]*)(<\/body\s*>[\s\S]*)$/i.exec(html);
    return match ? {before: match[1], body: match[2], after: match[3]} : {before: '', body: html, after: ''};
  }

  async function uploadImage(blobInfo) {
    const form = new FormData();
    form.append('image', blobInfo.blob(), blobInfo.filename());
    let body;
    try {
      const response = await request.post('/upload', form);
      body = response?.data;
      if (response?.status === 200 && (body?.status === 200 || body?.status === '200') &&
          typeof body.data === 'string' && body.data.trim()) return body.data;
    } catch (error) {
      body = error?.response?.data;
    }
    throw new Error(typeof body?.msg === 'string' && body.msg.trim() ? body.msg : '图片上传失败，请重试');
  }

  const component = {
    name: 'tinymce',
    props: {
      value: {type: String, default: ''},
      height: {type: Number, default: 250},
      insertTxt: {type: String, default: ''},
      templateImages: {type: Boolean, default: false}
    },
    created() {
      this.editor = null;
      this.documentParts = mailDocument(this.value || '');
      this.editorDisposed = false;
    },
    mounted() {
      const language = localStorage.getItem('zjmf_lang_type');
      const languageCode = language === 'US' ? '' : language === 'HK' ? 'zh_TW' : 'zh_CN';
      const editorManager = window.hugerte;
      editorManager.init({
        target: this.$refs.target,
        ...(languageCode ? {language: languageCode, language_url: `${editorManager.baseURL}/langs/${languageCode}.js`} : {}),
        height: this.height,
        menubar: "edit insert format table",
        promotion: false,
        plugins: 'link lists image code table wordcount',
        toolbar: 'bold italic underline strikethrough | fontsize | forecolor backcolor | alignleft aligncenter alignright alignjustify | bullist numlist | outdent indent blockquote | undo redo | link unlink image table code | removeformat',
        image_advtab: true,
        automatic_uploads: true,
        images_file_types: 'jpeg,jpg,png,gif,bmp,webp',
        convert_urls: false,
        images_upload_handler: uploadImage,
        setup: editor => {
          this.editor = editor;
          if (this.templateImages) editor.on('PreInit', () => editor.parser.addAttributeFilter('src', nodes => {
            for (const node of nodes) {
              const source = node.attr('src');
              if (node.name === 'img' && variable.test(source)) {
                node.attr('data-mce-src', source);
                node.attr('src', placeholderImage);
              }
            }
          }));
          editor.on('init', () => {
            if (this.editorDisposed) return;
            this.setEditorValue(this.value, true);
          });
          editor.on('input change undo redo', () => {
            if (!editor.initialized || this.editorDisposed) return;
            const html = this.documentParts.before + editor.getContent() + this.documentParts.after;
            if (html !== this.value) this.$emit('input', html);
          });
          for (const event of ['focus', 'blur', 'change']) editor.on(event, value => this.$emit(event, value));
        }
      }).then(editors => {
        if (this.editorDisposed) for (const editor of editors) editor.remove();
      }).catch(error => {
        if (!this.editorDisposed) this.$message.error(error.message);
      });
    },
    beforeDestroy() {
      this.editorDisposed = true;
      this.editor?.remove();
      this.editor = null;
    },
    watch: {
      value(value) { if (this.editor?.initialized) this.setEditorValue(value); },
      insertTxt(text) { this.insertVariable(text); }
    },
    methods: {
      setEditorValue(value, initial = false) {
        const html = value || '';
        if (!initial && html === this.documentParts.before + this.editor.getContent() + this.documentParts.after) return;
        this.documentParts = mailDocument(html);
        this.editor.resetContent(this.documentParts.body);
      },
      insertVariable(text) {
        if (!text || !this.editor?.initialized) return;
        this.editor.focus();
        this.editor.insertContent(this.editor.dom.encode(text));
      }
    }
  };
  const {a: normalizeComponent} = requireModule('2877');
  const editor = normalizeComponent(component, __adminRender0, __adminStaticRenderFns0, false, null, null, null).exports;
  exports.a = {install(Vue) { Vue.component('TinymceEditor', editor); }};
}
</script>
