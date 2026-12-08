<template>
  <div style="display: contents">
    <el-form-item label="手机号" prop="mobile">
      <el-input v-model="form.mobile" clearable size="small" maxlength="20" autocomplete="tel"
        name="mobile" placeholder="13800138000 / +86-13800138000" />
    </el-form-item>
  </div>
</template>

<script>
export default function (module, exports, requireModule) {
  requireModule.r(exports);

  exports.values = (source = {}) => ({mobile: source.mobile || ''});
  exports.payload = form => ({mobile: form.mobile});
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
    props: {form: {type: Object, required: true}},
    render: __adminRender0,
    staticRenderFns: __adminStaticRenderFns0
  };
}
</script>
