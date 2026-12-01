<template>
  <div style="display: contents">
    <el-form-item label="手机号" prop="mobile">
      <el-input v-model="form.mobile" clearable size="small" maxlength="20" autocomplete="tel"
        name="mobile" placeholder="13800138000 / +86-13800138000" />
    </el-form-item>
    <el-form-item label="其他联系方式" prop="other_contact_type">
      <el-select :value="form.other_contact_type" size="small" name="other_contact_type"
        placeholder="不配置" @input="setType">
        <el-option v-for="(label, type) in types" :key="type" :label="label" :value="type" />
      </el-select>
    </el-form-item>
    <el-form-item v-if="form.other_contact_type" :label="form.other_contact_type === 'text' ? '联系说明' : 'Webhook URL'"
      prop="other_contact">
      <el-input v-model="form.other_contact" clearable size="small" maxlength="2048"
        name="other_contact" autocomplete="off"
        :placeholder="form.other_contact_type === 'text' ? '联系说明' : 'https://…'" />
    </el-form-item>
  </div>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);

  const fields = ['mobile', 'other_contact_type', 'other_contact'];
  exports.values = (source = {}) => Object.fromEntries(fields.map(key => [key, source[key] || '']));
  exports.default = {
    props: {form: {type: Object, required: true}},
    data() {
      return {
        types: {'': '不配置', text: '备注文本', wecom: '企业微信', dingtalk: '钉钉', feishu: '飞书', webhook: '通用 Webhook'}
      };
    },
    methods: {
      setType(type) {
        this.form.other_contact_type = type;
        if (!type) this.form.other_contact = '';
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
