<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRoute } from "vue-router";
import {
  ArrowRight,
  CheckCircle2,
  Clock3,
  CreditCard,
  ExternalLink,
  RefreshCw,
  ShieldCheck,
} from "@lucide/vue";
import QRCode from "qrcode";
import { commerce } from "@/api/commerce";
import type {
  Invoice,
  Payment,
  PaymentIntent,
  PaymentStatus,
} from "@/api/commerce";
import { errorMessage } from "@/api/http";
import { money } from "@/modules/commerce/safety";
import { useCheckoutStore } from "@/stores/checkout";
const checkout = useCheckoutStore();
const route = useRoute();
const invoiceId = computed(() => Number(route.params.invoiceId));
const checkoutPreference = computed(() =>
  checkout.receipt?.invoiceId === invoiceId.value
    ? checkout.receipt.intent
    : undefined,
);
const invoice = ref<Invoice | null>(null),
  summary = ref<Payment | null>(null),
  intent = ref<PaymentIntent | null>(null);
const payment = ref(""),
  qr = ref(""),
  error = ref(""),
  loading = ref(false),
  busy = ref(false);
const status = ref<PaymentStatus | null>(null),
  polling = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined,
  polls = 0,
  epoch = 0;
const creditClient = computed(
  () => summary.value?.client ?? invoice.value?.client,
);
const paid = computed(
  () =>
    status.value?.state === "paid" || invoice.value?.detail.status === "Paid",
);
const closed = computed(
  () =>
    status.value?.state === "closed" ||
    ["Cancelled", "Refunded"].includes(invoice.value?.detail.status ?? ""),
);
const gatewayUrl = computed(() => {
  if (intent.value?.type !== "redirect") return "";
  try {
    const url = new URL(intent.value.url);
    return ["http:", "https:"].includes(url.protocol) &&
      !url.username &&
      !url.password
      ? url.href
      : "";
  } catch {
    return "";
  }
});
function stopPolling() {
  clearTimeout(timer);
  polling.value = false;
}
async function refreshStatus() {
  if (polling.value || !invoice.value) return;
  polling.value = true;
  const version = epoch;
  try {
    const result = await commerce.status(invoiceId.value);
    if (version !== epoch) return;
    status.value = result.data;
    if (status.value.state !== "pending") {
      intent.value = null;
      stopPolling();
    }
  } catch (failure) {
    if (version === epoch) error.value = errorMessage(failure);
  } finally {
    if (version === epoch) polling.value = false;
    if (
      version === epoch &&
      status.value?.state !== "paid" &&
      status.value?.state !== "closed" &&
      !document.hidden &&
      polls++ < 60
    )
      timer = setTimeout(refreshStatus, 3000);
  }
}
async function load() {
  epoch++;
  stopPolling();
  polls = 0;
  loading.value = true;
  busy.value = false;
  invoice.value = null;
  error.value = "";
  intent.value = null;
  qr.value = "";
  status.value = null;
  summary.value = null;
  const version = epoch;
  try {
    const response = await commerce.invoice(invoiceId.value);
    if (version !== epoch) return;
    invoice.value = response.data;
    const list = response.data.gateway_list ?? [];
    payment.value = list.some(
      (item) => item.name === response.data.detail.payment,
    )
      ? response.data.detail.payment
      : (list[0]?.name ?? "");
    if (!paid.value && !closed.value && payment.value) {
      const result = await commerce.payment(
        invoiceId.value,
        payment.value,
        true,
      );
      if (version === epoch) summary.value = result.data;
    }
    if (version === epoch) void refreshStatus();
  } catch (failure) {
    if (version === epoch) error.value = errorMessage(failure);
  } finally {
    if (version === epoch) loading.value = false;
  }
}
async function startPayment() {
  if (
    busy.value ||
    loading.value ||
    !invoice.value ||
    !payment.value ||
    paid.value ||
    closed.value
  )
    return;
  const version = epoch,
    id = invoiceId.value,
    gateway = payment.value;
  busy.value = true;
  error.value = "";
  intent.value = null;
  qr.value = "";
  try {
    const result = await commerce.payment(id, gateway);
    if (version !== epoch) return;
    summary.value = result.data;
    intent.value = result.data.intent ?? null;
    if (intent.value?.type === "qr") {
      const image = await QRCode.toDataURL(intent.value.value, {
        width: 256,
        margin: 2,
      });
      if (version !== epoch) return;
      qr.value = image;
    }
    polls = 0;
    stopPolling();
    void refreshStatus();
  } catch (failure) {
    if (version === epoch) error.value = errorMessage(failure);
  } finally {
    if (version === epoch) busy.value = false;
  }
}
async function useBalance(credit = false) {
  const version = epoch,
    id = invoiceId.value;
  if (
    busy.value ||
    loading.value ||
    !invoice.value ||
    paid.value ||
    closed.value ||
    !(await confirmAction({
      title: credit ? "使用信用额度支付" : "使用账户余额支付",
      message: credit
        ? "确认使用信用额度支付此账单？"
        : "确认使用账户余额支付此账单？",
      detail: `账单 #${invoiceId.value}。付款结果以服务器核验记录为准，请勿重复提交。`,
      confirmLabel: "确认支付",
      tone: "warning",
    }))
  )
    return;
  if (
    version !== epoch ||
    id !== invoiceId.value ||
    busy.value ||
    loading.value ||
    paid.value ||
    closed.value
  )
    return;
  busy.value = true;
  error.value = "";
  try {
    if (credit) await commerce.credit(id);
    else await commerce.balance(id);
    if (version === epoch) await load();
  } catch (failure) {
    if (version === epoch) error.value = errorMessage(failure);
  } finally {
    if (version === epoch) busy.value = false;
  }
}
async function removeBalance() {
  if (busy.value || loading.value || !invoice.value) return;
  const version = epoch,
    id = invoiceId.value;
  busy.value = true;
  error.value = "";
  try {
    await commerce.removeBalance(id);
    if (version === epoch) await load();
  } catch (failure) {
    if (version === epoch) error.value = errorMessage(failure);
  } finally {
    if (version === epoch) busy.value = false;
  }
}
function visibility() {
  stopPolling();
  if (!document.hidden && invoice.value && !paid.value && !closed.value) {
    polls = 0;
    void refreshStatus();
  }
}
watch(invoiceId, load, { immediate: true });
onMounted(() => document.addEventListener("visibilitychange", visibility));
onBeforeUnmount(() => {
  epoch++;
  stopPolling();
  document.removeEventListener("visibilitychange", visibility);
});
</script>
<template>
  <section>
    <div class="ui-page-title">
      <div>
        <p class="commerce-eyebrow">SECURE CHECKOUT</p>
        <h1>账单支付</h1>
        <p>账单 #{{ invoiceId }}</p>
      </div>
      <RouterLink class="ui-button" to="/billing"
        >查看全部账单 <ArrowRight :size="16"
      /></RouterLink>
    </div>
    <p v-if="error" class="commerce-error" role="alert">
      {{ error }}
      <button class="ui-button" :disabled="loading || busy" @click="load">
        重新加载
      </button>
    </p>
    <p v-if="loading" role="status">正在核对账单…</p>
    <div v-if="paid" class="ui-card payment-result">
      <CheckCircle2 :size="52" />
      <h2>支付成功</h2>
      <p>感谢您的信任，您可以前往服务管理查看开通进度。</p>
      <RouterLink
        class="ui-button ui-button--primary"
        :to="
          status?.host_ids[0] ? `/services/${status.host_ids[0]}` : '/services'
        "
        >查看我的服务 <ArrowRight :size="16"
      /></RouterLink>
    </div>
    <div v-else-if="closed" class="ui-card payment-result">
      <h2>账单已关闭</h2>
      <p>此账单已取消或退款，无需继续支付。</p>
      <RouterLink class="ui-button" to="/billing">返回账单列表</RouterLink>
    </div>
    <div v-else-if="invoice" class="payment-layout">
      <div class="payment-main">
        <article class="ui-card payment-card">
          <h2><CreditCard :size="21" /> 选择支付方式</h2>
          <p
            v-if="
              checkoutPreference === 'balance' ||
              checkoutPreference === 'credit'
            "
            class="ui-feedback"
            data-checkout-preference
          >
            您下单时选择了{{
              checkoutPreference === "credit" ? "信用额度" : "账户余额"
            }}支付，请核对金额后点击下方对应按钮确认付款。
          </p>
          <div class="payment-gateways">
            <label
              v-for="gateway in invoice.gateway_list"
              :key="gateway.name"
              :class="[
                'payment-gateway',
                { selected: payment === gateway.name },
              ]"
              ><input
                v-model="payment"
                type="radio"
                name="gateway"
                :value="gateway.name"
                :disabled="busy" />{{ gateway.title
              }}<ShieldCheck v-if="payment === gateway.name" :size="16"
            /></label>
          </div>
          <p v-if="!invoice.gateway_list?.length" class="commerce-muted">
            暂未配置在线支付方式，请联系财务支持或使用账户余额。
          </p>
          <div class="payment-balance">
            <span
              >账户余额
              <strong>{{
                money(summary?.credit ?? invoice.credit, invoice.currency)
              }}</strong></span
            ><button
              class="ui-button"
              :disabled="
                busy ||
                loading ||
                Number(summary?.credit ?? invoice.credit) <= 0
              "
              @click="useBalance()"
            >
              使用余额
            </button>
          </div>
          <div
            v-if="creditClient?.is_open_credit_limit"
            class="payment-balance"
          >
            <span
              >可用信用额
              <strong>{{
                money(creditClient.credit_limit_balance, invoice.currency)
              }}</strong></span
            ><button
              class="ui-button"
              :disabled="busy || loading"
              @click="useBalance(true)"
            >
              信用额支付
            </button>
          </div>
          <div v-if="Number(invoice.detail.credit) > 0" class="payment-balance">
            <span
              >账单已使用余额
              {{ money(invoice.detail.credit, invoice.currency) }}</span
            ><button
              class="ui-button"
              :disabled="busy || loading"
              @click="removeBalance"
            >
              移除余额
            </button>
          </div>
          <button
            class="ui-button ui-button--primary payment-start"
            :disabled="busy || loading || !payment"
            @click="startPayment"
          >
            {{ busy ? "正在处理…" : "确认支付" }} <ArrowRight :size="16" />
          </button>
          <div v-if="intent" class="payment-intent">
            <template v-if="intent.type === 'redirect'"
              ><a
                v-if="gatewayUrl"
                class="ui-button ui-button--primary"
                :href="gatewayUrl"
                target="_blank"
                rel="noopener noreferrer"
                >前往支付平台 <ExternalLink :size="16"
              /></a>
              <p>请在支付平台完成付款，随后返回此页确认支付结果。</p></template
            ><template v-else-if="intent.type === 'qr'"
              ><img
                v-if="qr"
                :src="qr"
                alt="扫码支付二维码"
                width="256"
                height="256"
              />
              <p>请使用对应支付应用扫码，付款后状态将自动更新。</p></template
            ><iframe
              v-else-if="intent.type === 'document'"
              title="支付网关专用页面"
              :srcdoc="intent.document"
              sandbox="allow-scripts allow-forms allow-popups allow-top-navigation-by-user-activation"
              referrerpolicy="no-referrer"
              class="payment-document"
            />
          </div>
          <div class="payment-status">
            <Clock3 :size="16" /><span>等待支付确认</span
            ><button
              class="ui-button ui-button--ghost"
              :disabled="polling"
              @click="refreshStatus"
            >
              <RefreshCw :size="15" /> 刷新状态
            </button>
          </div>
        </article>
        <article class="ui-card payment-card">
          <h2>账单明细</h2>
          <div
            class="payment-line"
            v-for="(item, index) in invoice.invoice_items"
            :key="index"
          >
            <p>{{ item.description }}</p>
            <strong>{{ money(item.amount, invoice.currency) }}</strong>
          </div>
        </article>
      </div>
      <aside class="ui-card payment-summary">
        <p class="commerce-muted">待支付金额</p>
        <strong>{{ money(invoice.detail.total, invoice.currency) }}</strong>
        <div>
          <span>账单编号</span><span>#{{ invoiceId }}</span>
        </div>
        <div>
          <span>账单状态</span
          ><span class="ui-badge">{{
            invoice.detail.status_zh || invoice.detail.status
          }}</span>
        </div>
        <p><ShieldCheck :size="15" /> 支付金额与结果由服务端核验</p>
      </aside>
    </div>
  </section>
</template>
<style scoped>
.commerce-eyebrow {
  font-size: 0.65rem;
  letter-spacing: 0.18em;
  color: var(--text-secondary);
  margin: 0 0 0.6rem;
}
.payment-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 20rem;
  gap: 1.5rem;
  align-items: start;
}
.payment-main {
  display: grid;
  gap: 1.5rem;
}
.payment-card {
  padding: 1.7rem;
}
.payment-card h2 {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  font-size: 1.1rem;
  margin: 0 0 1.6rem;
}
.payment-gateways {
  display: flex;
  gap: 0.8rem;
  flex-wrap: wrap;
  margin-bottom: 1.5rem;
}
.payment-gateway {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-control);
  padding: 1rem 1.5rem;
  cursor: pointer;
}
.payment-gateway.selected {
  background: var(--brand-soft);
  color: var(--brand);
  border-color: var(--brand);
}
.payment-gateway input {
  accent-color: var(--brand);
}
.payment-balance {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 1rem 0;
  border-top: 1px solid var(--border);
  font-size: 0.85rem;
}
.payment-balance strong {
  display: inline-block;
  margin-inline-start: 0.6rem;
  color: var(--brand);
}
.payment-start {
  margin-top: 1rem;
  min-width: 11rem;
  justify-content: center;
}
.payment-intent {
  text-align: center;
  padding: 2rem 0 1rem;
  border-top: 1px solid var(--border);
  margin-top: 1.5rem;
}
.payment-intent p {
  font-size: 0.85rem;
  color: var(--text-secondary);
}
.payment-document {
  border: 1px solid var(--border);
  width: 100%;
  height: 30rem;
  border-radius: var(--radius-control);
  background: var(--color-surface);
}
.payment-status {
  display: flex;
  gap: 0.6rem;
  align-items: center;
  margin-top: 1.5rem;
  font-size: 0.8rem;
  color: var(--text-secondary);
}
.payment-status button {
  margin-inline-start: auto;
}
.payment-line {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  border-top: 1px solid var(--border);
  padding: 1rem 0;
  font-size: 0.85rem;
}
.payment-line p {
  margin: 0;
  white-space: pre-line;
}
.payment-line strong {
  white-space: nowrap;
}
.payment-summary {
  padding: 1.7rem;
  position: sticky;
  top: 6rem;
}
.payment-summary > strong {
  display: block;
  font-size: 2rem;
  color: var(--brand);
  margin: 0.8rem 0 2rem;
}
.payment-summary > div {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.8rem 0;
  font-size: 0.85rem;
}
.payment-summary > p:last-child {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.75rem;
  color: var(--text-secondary);
  padding-top: 1.5rem;
  border-top: 1px solid var(--border);
}
.payment-result {
  text-align: center;
  padding: 4rem 1.5rem;
  color: var(--brand);
}
.payment-result p,
.commerce-muted {
  color: var(--text-secondary);
  font-size: 0.85rem;
}
.payment-result .ui-button {
  margin-top: 1.5rem;
}
.commerce-error {
  color: var(--danger);
}
@media (max-width: 1000px) {
  .payment-layout {
    grid-template-columns: 1fr;
  }
  .payment-summary {
    position: static;
  }
}
@media (max-width: 600px) {
  .payment-card {
    padding: 1.2rem;
  }
  .payment-line {
    flex-direction: column;
  }
  .payment-gateway {
    padding: 0.8rem 1rem;
  }
}
</style>
