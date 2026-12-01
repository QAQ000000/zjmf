<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, reactive, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { Download, KeyRound, RefreshCw, ShieldCheck } from "@lucide/vue";
import { request, downloadFile, errorMessage } from "@/api/http";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import { date } from "@/utils/format";
interface SslData {
  host: {
    id: number;
    name: string;
    status: string;
    domain: string;
    invoice_id: number;
  };
  order: Record<string, string | number | string[]>;
  product: { brand_name?: string; cert_type?: string; algorithm?: string };
  downloadable: boolean;
  countries: { iso: string; name_zh: string }[];
}
interface Verification {
  list?: { dnsNames: string; status: number }[];
  info?: {
    dnsNames?: string;
    dcvMethod?: string;
    recordType?: string;
    hostRecord?: string;
    hashValue?: string;
    filePath?: string;
    fileName?: string;
    email?: string;
    availableMethods?: string[];
  };
}
withDefaults(defineProps<{ embedded?: boolean }>(), { embedded: false });
const route = useRoute();
const auth = useAuthStore();
const endpoint = computed(() => `/hosts/${Number(route.params.id)}/ssl`);
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<SslData>(endpoint);
const busy = ref(false);
const error = ref("");
const success = ref("");
const editing = ref(false);
const verification = ref<Verification | null>(null);
const domain = ref("");
const method = ref("dns");
const precheck = ref<{
  is_companyInfo?: number;
  algorithm_tips?: string;
  flex_num?: number;
}>({});
const form = reactive<Record<string, string | number>>({
  is_csr: 0,
  country: "CN",
  joiCountry: "CN",
});
let actionVersion = 0;
watch(
  endpoint,
  () => {
    actionVersion++;
    busy.value = false;
    editing.value = false;
    verification.value = null;
    precheck.value = {};
    error.value = success.value = domain.value = "";
    for (const key of Object.keys(form)) delete form[key];
    Object.assign(form, { is_csr: 0, country: "CN", joiCountry: "CN" });
  },
  { flush: "sync" },
);
onBeforeUnmount(() => {
  actionVersion++;
});
const canManage = computed(
  () =>
    auth.can("manageproducts") &&
    !["Pending", "Deleted", "Cancelled"].includes(
      data.value?.host.status || "Pending",
    ),
);
const statusLabels: Record<string, string> = {
  Pending: "待支付",
  Active: "待申请",
  Verifiy_Active: "审核中",
  Issue_Active: "已签发",
  Overdue_Active: "即将到期",
  Deleted: "已过期 / 已删除",
  Cancelled: "已取消",
};
const contactFields = [
  ["lastname", "姓"],
  ["firstname", "名"],
  ["position", "职位"],
  ["email", "邮箱"],
  ["telephone", "联系电话"],
];
const companyFields = [
  ["orgName", "公司名称"],
  ["company_phone", "公司电话"],
  ["creditCode", "信用代码"],
  ["province", "省份 / 州"],
  ["locality", "城市"],
  ["address", "详细地址"],
  ["postalCode", "邮政编码"],
  ["joiProvince", "注册省份 / 州"],
  ["joiLocality", "注册城市"],
  ["registryAddr", "注册地址"],
  ["dateOfIncorporation", "注册日期"],
];
const methods = computed(() => {
  const available = verification.value?.info?.availableMethods;
  return ["dns", "file", "email"].filter((item) =>
    available?.length
      ? available.includes(item)
      : item !== "email" || verification.value?.info?.dcvMethod === "email",
  );
});
function field(key: string) {
  return String(data.value?.order[key] ?? "");
}
function stamp(key: string) {
  const value = Number(data.value?.order[key]);
  return value > 0 ? date(value) : "—";
}
async function execute<T>(
  action: string,
  body: Record<string, unknown> = {},
): Promise<T> {
  const version = actionVersion;
  const result = await request<T>(`${endpoint.value}/actions/${action}`, {
    method: "POST",
    body,
  });
  if (version !== actionVersion)
    throw new DOMException("服务已切换", "AbortError");
  return result.data;
}
async function prepareIssue() {
  const version = actionVersion;
  if (busy.value || !canManage.value) return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    precheck.value = await execute("issueBeforeCheckInfo");
    for (const key of [
      "used_domainNames",
      "domainNames",
      ...contactFields.map((item) => item[0]!),
      ...companyFields.map((item) => item[0]!),
      "country",
      "joiCountry",
    ])
      form[key] =
        field(key) || (["country", "joiCountry"].includes(key) ? "CN" : "");
    form.is_csr = Number(data.value?.order.is_csr || 0);
    form.csr_text = "";
    editing.value = true;
  } catch (failure) {
    if (version !== actionVersion) return;
    error.value = errorMessage(failure);
  } finally {
    if (version === actionVersion) busy.value = false;
  }
}
async function issue() {
  const target = endpoint.value,
    version = actionVersion;
  if (busy.value || !canManage.value) return;
  const extras = String(form.domainNames || "")
    .split(/[\r\n]+/)
    .filter((item) => item.trim());
  if (precheck.value.flex_num && extras.length > precheck.value.flex_num - 1) {
    error.value = `最多可添加 ${precheck.value.flex_num - 1} 个附加域名`;
    return;
  }
  if (
    !(await confirmAction({
      title: "提交证书签发申请",
      message: "确认提交证书签发申请？请核对域名、联系人与 CSR 信息。",
      detail: `服务 #${Number(route.params.id)}，主域名：${form.used_domainNames || "请核对表单"}。请再次检查域名、联系人与 CSR 信息。`,
      confirmLabel: "提交签发",
      tone: "warning",
    }))
  )
    return;
  if (
    version !== actionVersion ||
    target !== endpoint.value ||
    busy.value ||
    !canManage.value
  )
    return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await execute("issue", { ...form });
    editing.value = false;
    success.value = "证书申请已提交";
    await reload();
  } catch (failure) {
    if (version !== actionVersion) return;
    error.value = errorMessage(failure);
  } finally {
    if (version === actionVersion) busy.value = false;
  }
}
async function verify() {
  const version = actionVersion;
  if (busy.value || !canManage.value) return;
  busy.value = true;
  error.value = "";
  try {
    verification.value = await execute("getVerifiedInfo", {
      domainName: domain.value,
    });
    domain.value =
      verification.value?.info?.dnsNames ||
      verification.value?.list?.[0]?.dnsNames ||
      domain.value;
    method.value = verification.value?.info?.dcvMethod || "dns";
  } catch (failure) {
    if (version !== actionVersion) return;
    error.value = errorMessage(failure);
  } finally {
    if (version === actionVersion) busy.value = false;
  }
}
async function changeMethod() {
  const version = actionVersion;
  if (busy.value || !canManage.value) return;
  busy.value = true;
  error.value = "";
  try {
    await execute("replaceDcvMethod", {
      domainName: domain.value,
      verifyMethod: method.value,
    });
    verification.value = await execute("getVerifiedInfo", {
      domainName: domain.value,
    });
  } catch (failure) {
    if (version !== actionVersion) return;
    error.value = errorMessage(failure);
  } finally {
    if (version === actionVersion) busy.value = false;
  }
}
async function refreshVerification(cancel = false) {
  const target = endpoint.value,
    version = actionVersion;
  if (busy.value || !canManage.value) return;
  if (
    cancel &&
    !(await confirmAction({
      title: "取消证书审核",
      message: "确认取消当前证书审核？",
      detail: `服务 #${Number(route.params.id)}。取消后当前证书审核流程将终止，需要重新发起申请。`,
      confirmLabel: "取消审核",
      tone: "danger",
    }))
  )
    return;
  if (
    version !== actionVersion ||
    target !== endpoint.value ||
    busy.value ||
    !canManage.value
  )
    return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await execute(cancel ? "cancelVerify" : "getVerifiedStatus");
    verification.value = null;
    success.value = cancel ? "审核已取消" : "验证状态已刷新";
    await reload();
  } catch (failure) {
    if (version !== actionVersion) return;
    error.value = errorMessage(failure);
  } finally {
    if (version === actionVersion) busy.value = false;
  }
}
async function download() {
  const version = actionVersion;
  if (busy.value || !canManage.value) return;
  busy.value = true;
  error.value = "";
  try {
    await downloadFile(
      `${endpoint.value}/download`,
      `ssl-certificate-${Number(route.params.id)}.zip`,
    );
  } catch (failure) {
    if (version !== actionVersion) return;
    error.value = errorMessage(failure);
  } finally {
    if (version === actionVersion) busy.value = false;
  }
}
</script>
<template>
  <div class="ui-page">
    <header v-if="!embedded" class="ui-page-title">
      <div>
        <RouterLink :to="`/services/${Number(route.params.id)}`" class="ui-back"
          >← 服务详情</RouterLink
        >
        <h1>SSL 证书管理</h1>
        <p>申请证书、验证域名并下载签发文件</p>
      </div>
      <ShieldCheck :size="30" aria-hidden="true" />
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    />
    <PageState :loading="loading" :error="loadError" @retry="reload">
      <template v-if="data">
        <section class="ui-card">
          <div class="ui-section-header">
            <h2>{{ data.host.name }} #{{ data.host.id }}</h2>
            <span class="ui-badge">{{
              statusLabels[data.host.status] || data.host.status
            }}</span>
          </div>
          <dl class="ssl-details">
            <div>
              <dt>品牌 / 类型</dt>
              <dd>
                {{ data.product.brand_name || "—" }} /
                {{ data.product.cert_type || "—" }}
              </dd>
            </div>
            <div>
              <dt>主域名</dt>
              <dd>
                {{ field("used_domainNames") || data.host.domain || "—" }}
              </dd>
            </div>
            <div>
              <dt>附加域名</dt>
              <dd class="ssl-multiline">{{ field("domainNames") || "—" }}</dd>
            </div>
            <div>
              <dt>证书编号</dt>
              <dd>{{ field("certID") || "—" }}</dd>
            </div>
            <div>
              <dt>签发时间</dt>
              <dd>{{ stamp("issus_time") }}</dd>
            </div>
            <div>
              <dt>到期时间</dt>
              <dd>{{ stamp("due_time") }}</dd>
            </div>
            <div>
              <dt>企业验证</dt>
              <dd>
                {{
                  Number(
                    data.order.ovValidationStatus ||
                      data.order.evValidationStatus,
                  ) === 2002
                    ? "已验证"
                    : Number(
                          data.order.ovValidationStatus ||
                            data.order.evValidationStatus,
                        ) === 2001
                      ? "待验证"
                      : "无需验证 / 未提交"
                }}
              </dd>
            </div>
            <div>
              <dt>联系人</dt>
              <dd>
                {{ field("lastname") }}{{ field("firstname") }}
                {{ field("email") }}
              </dd>
            </div>
          </dl>
          <p
            v-if="data.host.status === 'Pending'"
            class="ui-notice ui-notice--info"
          >
            服务尚未支付。<RouterLink
              v-if="data.host.invoice_id"
              :to="`/billing/${data.host.invoice_id}`"
              >前往支付账单</RouterLink
            >
          </p>
          <div v-if="canManage" class="ui-actions ssl-actions">
            <button
              class="ui-button ui-button-primary"
              :disabled="busy"
              @click="prepareIssue"
            >
              <KeyRound :size="16" />{{
                data.downloadable ? "重新签发" : "申请签发"
              }}</button
            ><button class="ui-button" :disabled="busy" @click="verify">
              域名验证</button
            ><button
              class="ui-button"
              :disabled="busy"
              @click="refreshVerification(false)"
            >
              <RefreshCw :size="16" />检查验证状态</button
            ><button
              v-if="data.host.status === 'Verifiy_Active'"
              class="ui-button"
              :disabled="busy"
              @click="refreshVerification(true)"
            >
              取消审核</button
            ><button
              v-if="data.downloadable"
              class="ui-button"
              :disabled="busy"
              @click="download"
            >
              <Download :size="16" />下载证书
            </button>
          </div>
        </section>
        <section v-if="editing && canManage" class="ui-card">
          <h2>证书签发申请</h2>
          <p class="ui-description">
            通配符请使用 *.example.com。提交后由证书服务商校验信息。
          </p>
          <form class="ui-form ssl-form" @submit.prevent="issue">
            <div class="ui-field">
              <label for="ssl-domain">主域名</label
              ><input
                id="ssl-domain"
                v-model="form.used_domainNames"
                class="ui-input"
                required
                maxlength="255"
                placeholder="example.com"
              />
            </div>
            <div v-if="Number(precheck.flex_num || 1) > 1" class="ui-field">
              <label for="ssl-domains"
                >附加域名（最多
                {{ Number(precheck.flex_num) - 1 }} 个，每行一个）</label
              ><textarea
                id="ssl-domains"
                v-model="form.domainNames"
                class="ui-textarea"
              />
            </div>
            <div class="ui-field">
              <label for="ssl-csr-mode">CSR 生成方式</label
              ><select
                id="ssl-csr-mode"
                v-model="form.is_csr"
                class="ui-select"
              >
                <option :value="0">自动生成 CSR</option>
                <option :value="1">自行上传 CSR</option>
              </select>
            </div>
            <div v-if="Number(form.is_csr) === 1" class="ui-field">
              <label for="ssl-csr">CSR 内容</label
              ><textarea
                id="ssl-csr"
                v-model="form.csr_text"
                class="ui-textarea ssl-code"
                required
                :placeholder="
                  precheck.algorithm_tips ||
                  '-----BEGIN CERTIFICATE REQUEST-----'
                "
                rows="7"
              />
            </div>
            <h3>联系人信息</h3>
            <div class="ssl-form-grid">
              <div
                v-for="[key, label] in contactFields"
                :key="key"
                class="ui-field"
              >
                <label :for="`ssl-${key}`">{{ label }}</label
                ><input
                  :id="`ssl-${key}`"
                  v-model="form[key!]"
                  class="ui-input"
                  :type="key === 'email' ? 'email' : 'text'"
                  :required="key !== 'position'"
                  maxlength="254"
                />
              </div>
            </div>
            <template v-if="Number(precheck.is_companyInfo)"
              ><h3>企业信息</h3>
              <div class="ssl-form-grid">
                <div
                  v-for="[key, label] in companyFields"
                  :key="key"
                  class="ui-field"
                >
                  <label :for="`ssl-${key}`">{{ label }}</label
                  ><input
                    :id="`ssl-${key}`"
                    v-model="form[key!]"
                    class="ui-input"
                    required
                    maxlength="255"
                  />
                </div>
                <div
                  v-for="key in ['country', 'joiCountry']"
                  :key="key"
                  class="ui-field"
                >
                  <label :for="`ssl-${key}`">{{
                    key === "country" ? "所在国家 / 地区" : "注册国家 / 地区"
                  }}</label
                  ><select
                    v-if="data.countries.length"
                    :id="`ssl-${key}`"
                    v-model="form[key]"
                    class="ui-select"
                    required
                  >
                    <option
                      v-for="country in data.countries"
                      :key="country.iso"
                      :value="country.iso"
                    >
                      {{ country.name_zh }}（{{ country.iso }}）
                    </option></select
                  ><input
                    v-else
                    :id="`ssl-${key}`"
                    v-model="form[key]"
                    class="ui-input"
                    required
                    maxlength="2"
                    placeholder="CN"
                  />
                </div></div
            ></template>
            <div class="ui-actions">
              <button
                class="ui-button ui-button-primary"
                type="submit"
                :disabled="busy"
              >
                提交证书申请</button
              ><button
                class="ui-button"
                type="button"
                :disabled="busy"
                @click="editing = false"
              >
                取消
              </button>
            </div>
          </form>
        </section>
        <section v-if="verification && canManage" class="ui-card">
          <h2>域名所有权验证</h2>
          <div class="ssl-form-grid">
            <div class="ui-field">
              <label for="ssl-verify-domain">待验证域名</label
              ><select
                id="ssl-verify-domain"
                v-model="domain"
                class="ui-select"
                :disabled="busy"
                @change="verify"
              >
                <option
                  v-for="item in verification.list || []"
                  :key="item.dnsNames"
                  :value="item.dnsNames"
                >
                  {{ item.dnsNames }} ·
                  {{ Number(item.status) === 2002 ? "已验证" : "待验证" }}
                </option>
              </select>
            </div>
            <div class="ui-field">
              <label for="ssl-verify-method">验证方式</label
              ><select
                id="ssl-verify-method"
                v-model="method"
                class="ui-select"
                :disabled="busy"
                @change="changeMethod"
              >
                <option v-for="item in methods" :key="item" :value="item">
                  {{
                    { dns: "DNS 验证", file: "文件验证", email: "邮箱验证" }[
                      item
                    ]
                  }}
                </option>
              </select>
            </div>
          </div>
          <dl v-if="verification.info" class="ssl-details ssl-verify">
            <template v-if="verification.info.dcvMethod === 'dns'"
              ><div>
                <dt>记录类型</dt>
                <dd>{{ verification.info.recordType }}</dd>
              </div>
              <div>
                <dt>主机记录</dt>
                <dd>{{ verification.info.hostRecord }}</dd>
              </div></template
            ><template v-if="verification.info.dcvMethod === 'file'"
              ><div>
                <dt>文件目录</dt>
                <dd>{{ verification.info.filePath }}</dd>
              </div>
              <div>
                <dt>文件名称</dt>
                <dd>{{ verification.info.fileName }}</dd>
              </div></template
            >
            <div>
              <dt>
                {{
                  verification.info.dcvMethod === "email"
                    ? "验证邮箱"
                    : "验证内容"
                }}
              </dt>
              <dd>
                <code>{{
                  verification.info.dcvMethod === "email"
                    ? verification.info.email
                    : verification.info.hashValue
                }}</code>
              </dd>
            </div>
          </dl>
          <p class="ui-description">
            按上述信息完成域名验证配置后，点击“检查验证状态”。DNS 生效与 CA
            审核可能需要一定时间。
          </p>
        </section>
      </template>
    </PageState>
  </div>
</template>
<style scoped>
.ssl-details,
.ssl-form-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-5);
}
.ssl-details {
  margin: var(--space-6) 0;
}
.ssl-details dt {
  font-size: var(--font-size-sm);
  color: var(--text-secondary);
  margin-bottom: var(--space-2);
}
.ssl-details dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.ssl-multiline {
  white-space: pre-line;
}
.ssl-form {
  margin-top: var(--space-6);
}
.ssl-form h3 {
  margin: var(--space-5) 0 0;
}
.ssl-code {
  font-family: var(--font-mono);
}
.ssl-actions {
  flex-wrap: wrap;
}
.ssl-verify code {
  white-space: pre-wrap;
}
@media (max-width: 640px) {
  .ssl-details,
  .ssl-form-grid {
    grid-template-columns: 1fr;
  }
}
</style>
