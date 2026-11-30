<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { RefreshCw, ShieldCheck } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { ApiError, errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
interface ProviderField {
  field: string;
  title: string;
  type: string;
  required?: boolean;
  options?: Record<string, string>;
}
interface Provider {
  value: string;
  name: string;
  custom_fields?: ProviderField[];
}
interface VerificationData {
  message: {
    status: number;
    auth_real_name?: string;
    auth_card_number?: string;
    company_name?: string;
    auth_fail?: string;
  };
  method: Provider[];
  default: string;
  upload: number;
}
const router = useRouter();
const type = ref("personal");
const query = computed(() => ({ action: type.value }));
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<VerificationData>(ref("/real_name_auth"), query);
const form = reactive<Record<string, string>>({
  real_name: "",
  idcard: "",
  card_type: "1",
  phone: "",
  bank: "",
  company_name: "",
  company_organ_code: "",
  certifi_type: "",
});
const providerFields = reactive<Record<string, string>>({});
const files = reactive<Record<string, File>>({});
const images = ref<string[]>(["", ""]);
const uploading = ref(-1);
const busy = ref(false);
const error = ref("");
const success = ref("");
const selected = computed(() =>
  data.value?.method.find((item) => item.value === form.certifi_type),
);
const statuses: Record<number, string> = {
  0: "尚未认证",
  1: "认证通过",
  2: "认证未通过",
  3: "审核中",
  4: "已提交认证资料",
};
const statusLabel = computed(
  () => statuses[Number(data.value?.message.status ?? 0)] ?? "待处理",
);
const canSubmit = computed(
  () => ![1, 3].includes(Number(data.value?.message.status ?? 0)),
);
watch(data, (value) => {
  if (value) {
    const chosen =
      value.method.find(
        (item) => item.value === value.default || item.name === value.default,
      ) ?? value.method[0];
    form.certifi_type = chosen?.value ?? "";
  }
});
watch(type, () => {
  error.value = "";
  success.value = "";
  images.value = ["", ""];
  for (const key of Object.keys(files)) delete files[key];
});
function fileChanged(event: Event, key: string) {
  const file = (event.target as HTMLInputElement).files?.[0];
  if (file) files[key] = file;
  else delete files[key];
}
async function uploadIdentity(event: Event, index: number) {
  const file = (event.target as HTMLInputElement).files?.[0];
  if (!file) return;
  uploading.value = index;
  error.value = "";
  try {
    const body = new FormData();
    body.append("file", file);
    const result = await request("/upload/image", { method: "POST", body });
    if (typeof result.savename !== "string")
      throw new Error("图片上传未返回有效标识");
    images.value[index] = result.savename;
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    uploading.value = -1;
  }
}
async function submit() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    const body = new FormData();
    for (const [key, value] of Object.entries(form)) body.append(key, value);
    for (const [key, value] of Object.entries(providerFields))
      body.append(key, value);
    images.value.forEach((value, index) => {
      if (value) body.append(`idimage[${index}]`, value);
    });
    for (const [key, value] of Object.entries(files)) body.append(key, value);
    const result = await request<{ invoice_id?: number }>(
      type.value === "personal"
        ? "/real_name_auth/person"
        : "/real_name_auth/company",
      { method: "POST", body },
    );
    if (result.data?.invoice_id) {
      await router.push(`/payment/${result.data.invoice_id}`);
      return;
    }
    success.value = "认证资料已提交，请查看最新审核状态";
    await reload();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function refreshStatus() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    await request("/real_name_auth/status", {
      query: { type: form.certifi_type },
    });
    await reload();
  } catch (failure) {
    if (
      failure instanceof ApiError &&
      failure.payload.data &&
      typeof failure.payload.data === "object" &&
      "invoice_id" in failure.payload.data
    ) {
      await router.push(`/payment/${failure.payload.data.invoice_id}`);
    } else error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>实名认证</h1>
        <p>按照认证机构要求提交真实、有效的资料</p>
      </div>
      <button class="ui-button" :disabled="busy" @click="refreshStatus">
        <RefreshCw :size="16" aria-hidden="true" />刷新认证状态
      </button>
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    />
    <section class="ui-card">
      <div class="ui-tabs" role="tablist" aria-label="认证类型">
        <button
          class="ui-tab"
          role="tab"
          :aria-selected="type === 'personal'"
          @click="type = 'personal'"
        >
          个人认证</button
        ><button
          class="ui-tab"
          role="tab"
          :aria-selected="type === 'enterprises'"
          @click="type = 'enterprises'"
        >
          企业认证
        </button>
      </div>
      <PageState :loading="loading" :error="loadError" @retry="reload"
        ><template v-if="data"
          ><div class="verification-status">
            <ShieldCheck :size="28" aria-hidden="true" />
            <div>
              <h2>{{ statusLabel }}</h2>
              <p class="ui-muted">
                {{ data.message.auth_real_name }}
                {{ data.message.company_name }}
              </p>
              <p v-if="data.message.auth_fail" class="ui-error">
                {{ data.message.auth_fail }}
              </p>
            </div>
          </div>
          <form v-if="canSubmit" class="ui-form" @submit.prevent="submit">
            <div class="ui-form-grid">
              <div class="ui-field">
                <label for="verification-method">认证方式</label
                ><select
                  id="verification-method"
                  v-model="form.certifi_type"
                  class="ui-select"
                  required
                >
                  <option
                    v-for="method in data.method"
                    :key="method.value"
                    :value="method.value"
                  >
                    {{ method.name }}
                  </option>
                </select>
              </div>
              <div class="ui-field">
                <label for="verification-card-type">证件类型</label
                ><select
                  id="verification-card-type"
                  v-model="form.card_type"
                  class="ui-select"
                >
                  <option value="1">中国大陆身份证</option>
                  <option value="0">港澳台及其他证件</option>
                </select>
              </div>
              <div v-if="type === 'enterprises'" class="ui-field">
                <label for="verification-company">企业名称</label
                ><input
                  id="verification-company"
                  v-model="form.company_name"
                  class="ui-input"
                  required
                  maxlength="50"
                />
              </div>
              <div v-if="type === 'enterprises'" class="ui-field">
                <label for="verification-company-code">统一社会信用代码</label
                ><input
                  id="verification-company-code"
                  v-model="form.company_organ_code"
                  class="ui-input"
                  required
                  maxlength="100"
                />
              </div>
              <div class="ui-field">
                <label for="verification-name">{{
                  type === "personal" ? "真实姓名" : "法定代表人姓名"
                }}</label
                ><input
                  id="verification-name"
                  v-model="form.real_name"
                  class="ui-input"
                  required
                  maxlength="24"
                  autocomplete="name"
                />
              </div>
              <div class="ui-field">
                <label for="verification-id">证件号码</label
                ><input
                  id="verification-id"
                  v-model="form.idcard"
                  class="ui-input"
                  required
                  maxlength="100"
                  autocomplete="off"
                />
              </div>
              <div class="ui-field">
                <label for="verification-phone">联系手机</label
                ><input
                  id="verification-phone"
                  v-model="form.phone"
                  class="ui-input"
                  type="tel"
                  autocomplete="tel"
                />
              </div>
              <div class="ui-field">
                <label for="verification-bank"
                  >银行卡号（认证方式要求时填写）</label
                ><input
                  id="verification-bank"
                  v-model="form.bank"
                  class="ui-input"
                  autocomplete="off"
                />
              </div>
            </div>
            <div
              v-if="Number(data.upload) === 1 || form.card_type === '0'"
              class="ui-form-grid"
            >
              <div
                v-for="(label, index) in ['证件正面', '证件反面']"
                :key="label"
                class="ui-field"
              >
                <label :for="`identity-${index}`">{{ label }}</label
                ><input
                  :id="`identity-${index}`"
                  type="file"
                  accept="image/jpeg,image/png"
                  class="ui-input"
                  :required="!images[index]"
                  :disabled="uploading !== -1"
                  @change="uploadIdentity($event, index)"
                /><small>{{
                  uploading === index
                    ? "上传中…"
                    : images[index]
                      ? "图片已上传"
                      : "请上传清晰、完整的证件图片"
                }}</small>
              </div>
            </div>
            <div v-if="type === 'enterprises'" class="ui-form-grid">
              <div class="ui-field">
                <label for="verification-license">营业执照</label
                ><input
                  id="verification-license"
                  type="file"
                  accept="image/jpeg,image/png"
                  class="ui-input"
                  @change="fileChanged($event, 'business_license[]')"
                />
              </div>
              <div class="ui-field">
                <label for="verification-author">企业授权书（按机构要求）</label
                ><input
                  id="verification-author"
                  type="file"
                  accept="image/jpeg,image/png"
                  class="ui-input"
                  @change="fileChanged($event, 'certifi_author[]')"
                />
              </div>
            </div>
            <div
              v-for="field in selected?.custom_fields"
              :key="field.field"
              class="ui-field"
            >
              <label :for="`provider-${field.field}`"
                >{{ field.title }}<span v-if="field.required"> *</span></label
              ><select
                v-if="field.type === 'select'"
                :id="`provider-${field.field}`"
                v-model="providerFields[field.field]"
                class="ui-select"
                :required="field.required"
              >
                <option value="">请选择</option>
                <option
                  v-for="(label, value) in field.options"
                  :key="value"
                  :value="value"
                >
                  {{ label }}
                </option></select
              ><input
                v-else-if="field.type === 'file'"
                :id="`provider-${field.field}`"
                type="file"
                class="ui-input"
                :required="field.required"
                @change="fileChanged($event, field.field)"
              /><input
                v-else
                :id="`provider-${field.field}`"
                v-model="providerFields[field.field]"
                class="ui-input"
                :required="field.required"
              />
            </div>
            <div class="ui-actions">
              <button
                class="ui-button ui-button-primary"
                type="submit"
                :disabled="busy || uploading !== -1 || !form.certifi_type"
              >
                {{ busy ? "正在提交…" : "提交认证资料" }}
              </button>
            </div>
          </form></template
        ></PageState
      >
    </section>
  </div>
</template>
<style scoped>
.verification-status {
  display: flex;
  align-items: center;
  gap: var(--space-4);
  padding: var(--space-6) 0;
  color: var(--color-brand);
}
</style>
