<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import {
  ArrowLeft,
  ArrowRight,
  Pencil,
  ShoppingBag,
  Trash2,
} from "@lucide/vue";
import { commerce } from "@/api/commerce";
import type { Cart } from "@/api/commerce";
import { errorMessage } from "@/api/http";
import { checkoutPayload, money } from "@/modules/commerce/safety";
import { useAuthStore } from "@/stores/auth";
import { useCheckoutStore } from "@/stores/checkout";
const auth = useAuthStore(),
  router = useRouter();
const cart = ref<Cart | null>(null),
  loading = ref(false),
  busy = ref(false),
  error = ref("");
const terms = ref(false),
  promo = ref(""),
  payment = ref(""),
  notes = ref("");
const count = computed(
  () => cart.value?.items.reduce((sum, item) => sum + Number(item.qty), 0) ?? 0,
);
const termsUrl = computed(() => {
  const value = auth.bootstrap?.site.terms_url ?? "/terms";
  try {
    const url = new URL(value, location.origin);
    return ["http:", "https:"].includes(url.protocol) ? url.href : "/terms";
  } catch {
    return "/terms";
  }
});
async function load() {
  if (busy.value) return;
  loading.value = true;
  error.value = "";
  terms.value = false;
  try {
    cart.value = (await commerce.cart()).data;
    if (
      !payment.value ||
      !cart.value.gateways.some((item) => item.name === payment.value)
    )
      payment.value =
        cart.value.default_gateway || cart.value.gateways[0]?.name || "";
  } catch (failure) {
    error.value = errorMessage(failure);
    cart.value = null;
  } finally {
    loading.value = false;
  }
}
async function mutate(action: () => Promise<{ data: Cart }>) {
  if (busy.value || loading.value) return;
  busy.value = true;
  error.value = "";
  terms.value = false;
  try {
    cart.value = (await action()).data;
  } catch (failure) {
    error.value = errorMessage(failure);
    cart.value = null;
  } finally {
    busy.value = false;
  }
}
async function remove(position: number) {
  if (window.confirm("确定从购物车移除此商品？"))
    await mutate(() => commerce.remove(position));
}
async function quantity(position: number, event: Event) {
  const value = Number((event.target as HTMLInputElement).value);
  if (!Number.isInteger(value) || value <= 0) {
    error.value = "购买数量必须是正整数";
    return;
  }
  await mutate(() => commerce.quantity(position, value));
}
async function checkout() {
  if (busy.value || loading.value) return;
  if (!auth.isAuthenticated) {
    await router.push({ path: "/login", query: { redirect: "/client/cart" } });
    return;
  }
  if (!auth.can("orders")) {
    error.value = "此子账户没有下单权限";
    return;
  }
  let body: ReturnType<typeof checkoutPayload>;
  try {
    body = checkoutPayload(cart.value, terms.value, payment.value, notes.value);
  } catch (failure) {
    error.value = errorMessage(failure);
    return;
  }
  busy.value = true;
  error.value = "";
  try {
    const result = await commerce.checkout(body);
    const checkout = useCheckoutStore();
    checkout.capture(result.data, result.status);
    if (checkout.receipt?.invoiceId && auth.can("invoices"))
      await router.push(`/payment/${checkout.receipt.invoiceId}`);
    else if (checkout.receipt?.hostIds.length === 1 && auth.can("products"))
      await router.push(`/services/${checkout.receipt.hostIds[0]}`);
    else await router.push("/checkout/complete");
  } catch (failure) {
    error.value = errorMessage(failure);
    terms.value = false;
    cart.value = null;
  } finally {
    busy.value = false;
  }
}
function focus() {
  if (!document.hidden && !busy.value) void load();
}
onMounted(() => {
  void load();
  window.addEventListener("focus", focus);
});
onBeforeUnmount(() => window.removeEventListener("focus", focus));
</script>
<template>
  <section>
    <div class="ui-page-title">
      <div>
        <p class="commerce-eyebrow">YOUR SHOPPING CART</p>
        <h1>购物车</h1>
        <p>确认配置，一步开启您的服务</p>
      </div>
      <RouterLink class="ui-button" to="/catalog"
        ><ArrowLeft :size="16" /> 继续选购</RouterLink
      >
    </div>
    <div class="commerce-checkout-steps">
      <span>1 选择产品</span><ArrowRight :size="15" /><strong>2 确认订单</strong
      ><ArrowRight :size="15" /><span>3 完成支付</span>
    </div>
    <p v-if="error" class="commerce-error" role="alert">
      {{ error }}
      <button class="ui-button" :disabled="loading || busy" @click="load">
        刷新购物车
      </button>
    </p>
    <p v-if="loading" role="status">正在更新购物车与价格…</p>
    <div
      v-if="cart?.items.length"
      class="cart-layout"
      :aria-busy="busy || loading"
    >
      <div class="cart-main">
        <div v-if="cart.raw_count > cart.items.length" class="commerce-notice">
          部分商品已不可用，本次仅结算下列有效商品。
        </div>
        <article
          v-for="item in cart.items"
          :key="`${cart.revision}-${item.position}`"
          class="ui-card cart-item"
        >
          <div class="cart-item-head">
            <h2>{{ item.productsname }}</h2>
            <div>
              <RouterLink
                class="ui-button ui-button--ghost"
                :to="`/catalog/${item.productid}/configure?position=${item.position}`"
                :aria-label="`编辑 ${item.productsname}`"
                ><Pencil :size="16" /></RouterLink
              ><button
                class="ui-button ui-button--ghost"
                :disabled="busy || loading"
                :aria-label="`移除 ${item.productsname}`"
                @click="remove(item.position)"
              >
                <Trash2 :size="16" />
              </button>
            </div>
          </div>
          <div class="cart-item-body">
            <div>
              <p class="commerce-muted">
                {{ item.billingcycle_desc || item.billingcycle }}
              </p>
              <dl v-if="item.configuration?.length">
                <template
                  v-for="(option, index) in item.configuration"
                  :key="index"
                  ><dt>{{ option.label }}</dt>
                  <dd>{{ option.value }}</dd></template
                >
              </dl>
            </div>
            <div class="cart-item-amount">
              <label v-if="Number(item.allow_qty) === 1"
                >数量
                <input
                  :value="item.qty"
                  class="ui-input"
                  type="number"
                  min="1"
                  :disabled="busy || loading"
                  @change="quantity(item.position, $event)" /></label
              ><span v-else class="commerce-muted">数量 {{ item.qty }}</span
              ><strong>{{
                money(
                  Number(item.pricing ?? 0) + Number(item.setup_pricing ?? 0),
                  cart.currency,
                )
              }}</strong>
            </div>
          </div>
        </article>
        <div class="ui-card cart-notes">
          <label for="order-notes"
            >订单备注 <span class="commerce-muted">（选填）</span></label
          ><textarea
            v-model="notes"
            id="order-notes"
            class="ui-input"
            placeholder="如有特殊需求，请先与我们沟通确认"
            maxlength="200"
            rows="3"
          />
        </div>
      </div>
      <aside class="ui-card cart-summary">
        <h2>订单摘要</h2>
        <div class="cart-summary-row">
          <span>商品数量</span><strong>{{ count }} 件</strong>
        </div>
        <form
          class="cart-promo"
          @submit.prevent="mutate(() => commerce.promotion(promo))"
        >
          <label for="promotion">优惠码</label>
          <div>
            <input
              v-model="promo"
              id="promotion"
              class="ui-input"
              autocomplete="off"
              placeholder="输入优惠码"
              maxlength="128"
              :disabled="busy || loading"
            /><button class="ui-button" :disabled="!promo || busy || loading">
              使用
            </button>
          </div>
        </form>
        <div v-if="cart.promotion" class="cart-promo-applied">
          <span>{{ cart.promotion.promo_desc || cart.promotion.promo }}</span
          ><button
            class="ui-button ui-button--ghost"
            :disabled="busy || loading"
            aria-label="移除优惠码"
            @click="mutate(commerce.removePromotion)"
          >
            ×
          </button>
        </div>
        <p v-if="cart.promotion_error" class="commerce-error">
          {{ cart.promotion_error }}
        </p>
        <label
          v-if="cart.gateways.length"
          class="cart-payment-label"
          for="checkout-payment"
          >支付方式<select
            v-model="payment"
            id="checkout-payment"
            class="ui-input"
          >
            <option
              v-for="gateway in cart.gateways"
              :key="gateway.name"
              :value="gateway.name"
            >
              {{ gateway.title }}
            </option>
          </select></label
        >
        <div class="cart-summary-total">
          <span>应付金额</span
          ><strong>{{ money(cart.total, cart.currency) }}</strong>
        </div>
        <label class="cart-terms"
          ><input
            v-model="terms"
            type="checkbox"
            :disabled="busy || loading"
          /><span
            >我已阅读并同意
            <a :href="termsUrl" target="_blank" rel="noopener noreferrer"
              >服务条款</a
            ></span
          ></label
        ><button
          class="ui-button ui-button--primary cart-submit"
          :disabled="
            busy ||
            loading ||
            !terms ||
            (auth.isAuthenticated && !auth.can('orders'))
          "
          @click="checkout"
        >
          {{
            busy
              ? "正在处理…"
              : auth.isAuthenticated
                ? "提交订单"
                : "登录并结算"
          }}<ArrowRight :size="16" />
        </button>
        <p class="commerce-muted">安全结算 · 服务端确认价格与库存</p>
      </aside>
    </div>
    <div v-else-if="cart && !loading" class="ui-card commerce-empty">
      <ShoppingBag :size="48" />
      <h2>购物车还是空的</h2>
      <p>挑选适合您的产品，开始下一段云上之旅。</p>
      <RouterLink class="ui-button ui-button--primary" to="/catalog"
        >去选购产品 <ArrowRight :size="16"
      /></RouterLink>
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
.commerce-checkout-steps {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 1.5rem;
  padding: 1rem 0 2rem;
  font-size: 0.85rem;
  color: var(--text-secondary);
}
.commerce-checkout-steps strong {
  color: var(--brand);
}
.cart-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 20rem;
  gap: 1.5rem;
  align-items: start;
}
.cart-main {
  display: grid;
  gap: 1.2rem;
}
.cart-item,
.cart-notes {
  padding: 1.5rem;
}
.cart-item-head,
.cart-item-body {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
}
.cart-item-head {
  align-items: center;
  padding-bottom: 1rem;
  border-bottom: 1px solid var(--border);
}
.cart-item-head h2 {
  font-size: 1rem;
  margin: 0;
}
.cart-item-head > div {
  display: flex;
  gap: 0.3rem;
}
.cart-item-body {
  padding-top: 1rem;
}
.cart-item-body dl {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 0.5rem 1rem;
  font-size: 0.8rem;
}
.cart-item-body dt {
  color: var(--text-secondary);
}
.cart-item-body dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.cart-item-amount {
  display: flex;
  flex-direction: column;
  align-items: end;
  justify-content: center;
  gap: 1rem;
  white-space: nowrap;
}
.cart-item-amount label {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.8rem;
}
.cart-item-amount input {
  width: 5rem;
}
.cart-item-amount strong {
  color: var(--brand);
  font-size: 1.1rem;
}
.cart-notes label {
  display: block;
  font-size: 0.85rem;
  margin-bottom: 0.8rem;
}
.cart-notes textarea {
  resize: vertical;
  width: 100%;
}
.cart-summary {
  padding: 1.5rem;
  position: sticky;
  top: 6rem;
}
.cart-summary h2 {
  font-size: 1.1rem;
  margin: 0 0 1.5rem;
}
.cart-summary-row {
  display: flex;
  justify-content: space-between;
  font-size: 0.85rem;
}
.cart-promo {
  margin: 1.5rem 0;
}
.cart-promo label {
  display: block;
  font-size: 0.8rem;
  margin-bottom: 0.6rem;
}
.cart-promo > div {
  display: flex;
  gap: 0.5rem;
}
.cart-promo input {
  min-width: 0;
  flex: 1;
}
.cart-promo-applied {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 0.8rem;
  color: var(--brand);
}
.cart-payment-label {
  font-size: 0.85rem;
  display: grid;
  gap: 0.6rem;
}
.cart-summary-total {
  padding: 1.5rem 0;
  margin-top: 1.2rem;
  border-top: 1px solid var(--border);
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 0.85rem;
}
.cart-summary-total strong {
  color: var(--brand);
  font-size: 1.5rem;
}
.cart-terms {
  display: flex;
  gap: 0.6rem;
  align-items: start;
  font-size: 0.75rem;
  line-height: 1.6;
}
.cart-terms input {
  accent-color: var(--brand);
  margin-top: 0.2rem;
}
.cart-submit {
  width: 100%;
  justify-content: center;
  margin-top: 1.3rem;
}
.commerce-muted {
  font-size: 0.8rem;
  color: var(--text-secondary);
}
.commerce-error {
  color: var(--danger);
}
.commerce-notice {
  padding: 1rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-control);
  color: var(--text-secondary);
  font-size: 0.85rem;
}
.commerce-empty {
  text-align: center;
  padding: 5rem 1rem;
  color: var(--text-secondary);
}
.commerce-empty h2 {
  color: var(--text-primary);
}
.commerce-empty .ui-button {
  margin-top: 1.5rem;
}
@media (max-width: 1000px) {
  .cart-layout {
    grid-template-columns: 1fr;
  }
  .cart-summary {
    position: static;
  }
}
@media (max-width: 600px) {
  .commerce-checkout-steps {
    gap: 0.6rem;
    font-size: 0.7rem;
  }
  .cart-item,
  .cart-notes {
    padding: 1rem;
  }
  .cart-item-body {
    flex-direction: column;
  }
  .cart-item-amount {
    flex-direction: row;
    justify-content: space-between;
  }
}
</style>
