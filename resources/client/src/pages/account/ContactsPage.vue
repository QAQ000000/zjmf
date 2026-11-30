<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, reactive, ref, watch } from "vue";
import { Plus, Save, Trash2, Users } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
interface Contact {
  id: number;
  username: string;
  email: string;
  permissions_arr?: string[];
  permissions?: string;
  [key: string]: unknown;
}
interface ContactData {
  contact_list: { id: number; username: string; email: string }[];
  contact_data?: Contact;
  cid?: number;
  permissions: { name: string; name_zh?: string; name_zh_cn?: string }[];
}
const auth = useAuthStore();
const selected = ref(0);
const creating = ref(false);
const query = computed(() => ({ cid: selected.value }));
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<ContactData>(ref("/contacts"), query);
const form = reactive<Record<string, string | number>>({});
const permissions = ref<string[]>([]);
const busy = ref(false);
const error = ref("");
const success = ref("");
const isPrimary = computed(() => auth.bootstrap?.auth.contact_id === 0);
const textFields = [
  { name: "username", label: "姓名" },
  { name: "companyname", label: "公司名称" },
  { name: "email", label: "邮箱" },
  { name: "phonenumber", label: "手机号码" },
  { name: "country", label: "国家/地区" },
  { name: "province", label: "省份" },
  { name: "city", label: "城市" },
  { name: "region", label: "区/县" },
  { name: "address1", label: "联系地址" },
  { name: "address2", label: "附加地址" },
  { name: "postcode", label: "邮政编码" },
];
function loadForm(contact?: Contact) {
  for (const item of textFields)
    form[item.name] = String(contact?.[item.name] ?? "");
  for (const key of [
    "sex",
    "generalemails",
    "invoiceemails",
    "productemails",
    "supportemails",
  ])
    form[key] = Number(contact?.[key] ?? 0);
  form.status = Number(contact?.status ?? 1);
  form.password = "";
  permissions.value =
    contact?.permissions_arr ??
    String(contact?.permissions ?? "")
      .split(",")
      .filter(Boolean);
}
watch(data, (value) => {
  if (!creating.value) loadForm(value?.contact_data);
});
function create() {
  creating.value = true;
  loadForm();
  error.value = "";
  success.value = "";
}
function choose(id: number) {
  creating.value = false;
  selected.value = id;
  if (data.value?.contact_data?.id === id) loadForm(data.value.contact_data);
}
async function save() {
  if (busy.value || !isPrimary.value) return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await request("/contacts", {
      method: "POST",
      body: {
        ...form,
        cid: creating.value ? 0 : Number(data.value?.contact_data?.id ?? 0),
        permissions: permissions.value,
      },
    });
    creating.value = false;
    success.value = "联系人已保存";
    await reload();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function remove() {
  const cid = data.value?.contact_data?.id;
  if (!cid || busy.value || !(await confirmAction({title:"删除联系人",message:"确认删除该联系人？",detail:`联系人：${data.value?.contact_data?.username || data.value?.contact_data?.email || `#${cid}`}。删除后该子账号将无法继续登录。`,confirmLabel:"删除联系人",tone:"danger"}))) return;
  if(busy.value)return;
  busy.value = true;
  error.value = "";
  try {
    await request("/contacts", { method: "DELETE", body: { cid } });
    selected.value = 0;
    creating.value = false;
    await reload();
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
        <h1>联系人管理</h1>
        <p>为子账号分配独立登录与业务权限</p>
      </div>
      <button
        v-if="isPrimary"
        class="ui-button ui-button-primary"
        @click="create"
      >
        <Plus :size="17" aria-hidden="true" />添加联系人
      </button>
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    /><PageState :loading="loading" :error="loadError" @retry="reload"
      ><div class="contacts-layout">
        <aside class="ui-card">
          <h2><Users :size="17" aria-hidden="true" /> 联系人</h2>
          <div class="contacts-list">
            <button
              v-for="contact in data?.contact_list"
              :key="contact.id"
              :class="[
                'contact-item',
                {
                  selected: !creating && contact.id === data?.contact_data?.id,
                },
              ]"
              @click="choose(contact.id)"
            >
              <strong>{{ contact.username || contact.email }}</strong
              ><small>{{ contact.email }}</small>
            </button>
            <p v-if="!data?.contact_list.length" class="ui-muted">暂无联系人</p>
          </div>
        </aside>
        <section class="ui-card">
          <form
            v-if="creating || data?.contact_data"
            class="ui-form"
            @submit.prevent="save"
          >
            <h2>{{ creating ? "添加联系人" : "联系人资料" }}</h2>
            <fieldset class="ui-fieldset" :disabled="!isPrimary || busy">
              <div class="ui-form-grid">
                <div
                  v-for="field in textFields"
                  :key="field.name"
                  class="ui-field"
                >
                  <label :for="`contact-${field.name}`">{{ field.label }}</label
                  ><input
                    :id="`contact-${field.name}`"
                    v-model="form[field.name]"
                    class="ui-input"
                    :type="field.name === 'email' ? 'email' : 'text'"
                    :required="field.name === 'email'"
                    maxlength="100"
                  />
                </div>
                <div class="ui-field">
                  <label for="contact-status">账号状态</label
                  ><select
                    id="contact-status"
                    v-model="form.status"
                    class="ui-select"
                  >
                    <option :value="1">启用登录</option>
                    <option :value="0">仅联系人</option>
                    <option :value="2">关闭</option>
                  </select>
                </div>
                <div class="ui-field">
                  <label for="contact-password">{{
                    creating ? "登录密码" : "修改密码（留空保留）"
                  }}</label
                  ><input
                    id="contact-password"
                    v-model="form.password"
                    class="ui-input"
                    type="password"
                    autocomplete="new-password"
                    :required="creating && Number(form.status) === 1"
                    minlength="6"
                    maxlength="32"
                  />
                </div>
              </div>
              <div class="ui-field">
                <label>访问权限</label>
                <div class="ui-form-grid">
                  <label
                    v-for="permission in data?.permissions"
                    :key="permission.name"
                    class="ui-checkbox"
                    ><input
                      v-model="permissions"
                      type="checkbox"
                      :value="permission.name"
                    />{{
                      permission.name_zh ||
                      permission.name_zh_cn ||
                      permission.name
                    }}</label
                  >
                </div>
              </div>
              <div class="ui-field">
                <label>邮件通知</label>
                <div class="ui-row">
                  <label
                    v-for="item in [
                      { key: 'generalemails', label: '通用通知' },
                      { key: 'invoiceemails', label: '账单通知' },
                      { key: 'productemails', label: '产品通知' },
                      { key: 'supportemails', label: '工单通知' },
                    ]"
                    :key="item.key"
                    class="ui-checkbox"
                    ><input
                      v-model="form[item.key]"
                      type="checkbox"
                      :true-value="1"
                      :false-value="0"
                    />{{ item.label }}</label
                  >
                </div>
              </div>
              <div v-if="isPrimary" class="ui-actions">
                <button
                  class="ui-button ui-button-primary"
                  type="submit"
                  :disabled="busy"
                >
                  <Save :size="17" aria-hidden="true" />保存联系人</button
                ><button
                  v-if="!creating"
                  class="ui-button ui-button-danger"
                  type="button"
                  @click="remove"
                >
                  <Trash2 :size="16" aria-hidden="true" />删除联系人
                </button>
              </div>
            </fieldset>
            <p v-if="!isPrimary" class="ui-muted">
              联系人资料的新增、修改与删除由主账号管理。
            </p>
          </form>
          <p v-else class="ui-empty">选择或添加一个联系人</p>
        </section>
      </div></PageState
    >
  </div>
</template>
<style scoped>
.contacts-layout {
  display: grid;
  grid-template-columns: 260px minmax(0, 1fr);
  gap: var(--space-6);
  align-items: start;
}
.contacts-list {
  display: grid;
  gap: var(--space-2);
  margin-top: var(--space-4);
}
.contact-item {
  padding: var(--space-3);
  border: 1px solid transparent;
  background: transparent;
  border-radius: var(--radius-control);
  text-align: left;
  color: var(--color-text);
  display: grid;
  gap: var(--space-1);
  overflow-wrap: anywhere;
}
.contact-item.selected {
  background: var(--color-brand-subtle);
  color: var(--color-brand);
  border-color: var(--color-brand);
}
.contact-item small {
  color: var(--color-text-secondary);
}
@media (max-width: 1000px) {
  .contacts-layout {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
