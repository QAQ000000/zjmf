<script setup lang="ts">
import { reactive, ref, watch } from "vue";
import { Save } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import type { RegistrationField } from "@/composables/useAuthOptions";
interface Profile {
  user: Record<string, string | number>;
  customs: RegistrationField[];
  gateways: { name: string; title: string }[];
}
const auth = useAuthStore();
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<Profile>(ref("/profile"));
const form = reactive<Record<string, string | number>>({});
const custom = reactive<Record<string, string>>({});
const busy = ref(false);
const error = ref("");
const success = ref("");
const fields = [
  { name: "username", label: "用户名", required: true, max: 20 },
  { name: "companyname", label: "公司名称", max: 20 },
  { name: "profession", label: "职业", max: 20 },
  { name: "qq", label: "QQ", max: 20 },
  { name: "country", label: "国家/地区", max: 30 },
  { name: "province", label: "省份", max: 30 },
  { name: "city", label: "城市", max: 30 },
  { name: "region", label: "区/县", max: 30 },
  { name: "address1", label: "联系地址", max: 50 },
  { name: "postcode", label: "邮政编码", max: 6 },
  { name: "signature", label: "个性签名", max: 20 },
];
watch(data, (value) => {
  if (!value) return;
  for (const item of fields) form[item.name] = value.user[item.name] ?? "";
  for (const key of [
    "sex",
    "currency",
    "defaultgateway",
    "language",
    "marketing_emails_opt_in",
    "send_close",
  ])
    form[key] = value.user[key] ?? "";
  for (const item of value.customs ?? [])
    custom[String(item.id)] = String(item.value ?? "");
});
function fieldOptions(field: RegistrationField) {
  return Array.isArray(field.fieldoptions)
    ? field.fieldoptions
    : (field.fieldoptions ?? "").split(",");
}
async function save() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await request("/profile", {
      method: "PUT",
      body: { ...form, custom: { ...custom } },
    });
    success.value = "资料已保存";
    await reload();
    await auth.initialize(true);
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>个人资料</h1>
        <p>维护您的账号信息与联系资料</p>
      </div>
      <RouterLink v-if="auth.can('contacts')" to="/contacts" class="ui-button"
        >联系人管理</RouterLink
      >
    </header>
    <section class="ui-card">
      <PageState :loading="loading" :error="loadError" @retry="reload"
        ><form v-if="data" class="ui-form" @submit.prevent="save">
          <FormFeedback :message="error" /><FormFeedback
            :message="success"
            tone="success"
          />
          <div class="ui-form-grid">
            <div v-for="field in fields" :key="field.name" class="ui-field">
              <label :for="`profile-${field.name}`"
                >{{ field.label }}<span v-if="field.required"> *</span></label
              ><input
                :id="`profile-${field.name}`"
                v-model="form[field.name]"
                class="ui-input"
                :required="field.required"
                :maxlength="field.max"
              />
            </div>
            <div class="ui-field">
              <label for="profile-sex">性别</label
              ><select id="profile-sex" v-model="form.sex" class="ui-select">
                <option :value="0">未设置</option>
                <option :value="1">男</option>
                <option :value="2">女</option>
              </select>
            </div>
            <div class="ui-field">
              <label>邮箱</label>
              <p>
                {{ data.user.email || "未绑定" }}
                <RouterLink to="/security">修改绑定</RouterLink>
              </p>
            </div>
            <div class="ui-field">
              <label>手机号码</label>
              <p>
                {{ data.user.phonenumber || "未绑定" }}
                <RouterLink to="/security">修改绑定</RouterLink>
              </p>
            </div>
            <div class="ui-field">
              <label for="profile-gateway">默认支付方式</label
              ><select
                id="profile-gateway"
                v-model="form.defaultgateway"
                class="ui-select"
              >
                <option value="">使用站点默认</option>
                <option
                  v-for="gateway in data.gateways"
                  :key="gateway.name"
                  :value="gateway.name"
                >
                  {{ gateway.title }}
                </option>
              </select>
            </div>
          </div>
          <div v-for="field in data.customs" :key="field.id" class="ui-field">
            <label :for="`profile-custom-${field.id}`"
              >{{ field.fieldname
              }}<span v-if="Number(field.required) === 1"> *</span></label
            ><select
              v-if="field.fieldtype === 'dropdown'"
              :id="`profile-custom-${field.id}`"
              v-model="custom[String(field.id)]"
              class="ui-select"
              :required="Number(field.required) === 1"
            >
              <option value="">请选择</option>
              <option
                v-for="value in fieldOptions(field)"
                :key="value"
                :value="value"
              >
                {{ value }}
              </option></select
            ><textarea
              v-else-if="field.fieldtype === 'textarea'"
              :id="`profile-custom-${field.id}`"
              v-model="custom[String(field.id)]"
              class="ui-textarea"
              :required="Number(field.required) === 1"
            /><label
              v-else-if="field.fieldtype === 'tickbox'"
              class="ui-checkbox"
              ><input
                :id="`profile-custom-${field.id}`"
                v-model="custom[String(field.id)]"
                type="checkbox"
                true-value="on"
                false-value=""
                :required="Number(field.required) === 1"
              />是</label
            ><input
              v-else
              :id="`profile-custom-${field.id}`"
              v-model="custom[String(field.id)]"
              class="ui-input"
              :type="field.fieldtype === 'password' ? 'password' : 'text'"
              :required="Number(field.required) === 1"
            /><small>{{ field.description }}</small>
          </div>
          <label class="ui-checkbox"
            ><input
              v-model="form.marketing_emails_opt_in"
              type="checkbox"
              :true-value="1"
              :false-value="0"
            />接收产品与营销通知</label
          >
          <div class="ui-actions">
            <button
              class="ui-button ui-button-primary"
              type="submit"
              :disabled="busy"
            >
              <Save :size="17" aria-hidden="true" />{{
                busy ? "正在保存…" : "保存资料"
              }}
            </button>
          </div>
        </form></PageState
      >
    </section>
  </div>
</template>
