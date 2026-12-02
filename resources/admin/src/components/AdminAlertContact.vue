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
      prop="other_contact" :rules="{validator: validateTarget, trigger: 'blur'}">
      <el-input v-model="form.other_contact" clearable size="small" maxlength="2048" :show-password="form.other_contact_type !== 'text'"
        name="other_contact" autocomplete="off"
        :placeholder="keepsStoredContact ? '已配置，留空保留现值' : (form.other_contact_type === 'text' ? '联系说明' : 'https://…')" />
      <el-button v-if="keepsStoredContact" type="text" @click="setType('')">清除已配置的联系方式</el-button>
    </el-form-item>
  </div>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);

  exports.values = (source = {}) => ({
    mobile: source.mobile || '',
    other_contact_type: source.other_contact_type || '',
    other_contact: '',
    other_contact_configured: Boolean(source.other_contact_configured)
  });
  exports.payload = (form, saved) => {
    const {mobile, other_contact_type, other_contact} = form;
    const replacing = other_contact_type !== saved.other_contact_type || other_contact !== '';
    return replacing ? {mobile, other_contact_type, other_contact} : {mobile};
  };
  exports.displayProfile = ({id, user_login, user_nickname}) => ({
    ...(Number.isInteger(id) || (typeof id === 'string' && /^\d+$/.test(id)) ? {id} : {}),
    user_login: typeof user_login === 'string' ? user_login : '',
    user_nickname: typeof user_nickname === 'string' ? user_nickname : ''
  });
  exports.readProfile = storage => {
    const raw = storage.getItem('userInfo');
    if (raw === null) return null;
    let source;
    try {
      source = JSON.parse(raw);
    } catch {
      storage.removeItem('userInfo');
      return null;
    }
    if (!source || typeof source !== 'object' || Array.isArray(source)) {
      storage.removeItem('userInfo');
      return null;
    }
    const profile = exports.displayProfile(source);
    const safe = JSON.stringify(profile);
    if (safe !== raw) storage.setItem('userInfo', safe);
    return profile;
  };
  exports.default = {
    props: {form: {type: Object, required: true}, saved: {type: Object, default: () => ({})}},
    data() {
      return {
        types: {'': '不配置', text: '备注文本', wecom: '企业微信', dingtalk: '钉钉', feishu: '飞书', webhook: '通用 Webhook'}
      };
    },
    computed: {
      keepsStoredContact() {
        return this.saved.other_contact_configured && this.form.other_contact_type === this.saved.other_contact_type;
      }
    },
    methods: {
      setType(type) {
        this.form.other_contact_type = type;
        if (!type) this.form.other_contact = '';
      },
      validateTarget(_, value, done) {
        if (!this.keepsStoredContact && this.form.other_contact_type && !String(value ?? '').trim()) {
          return done(new Error('请填写新的联系方式'));
        }
        done();
      }
    },
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
