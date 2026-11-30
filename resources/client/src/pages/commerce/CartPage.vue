<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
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
import { ApiError, errorMessage } from "@/api/http";
import { checkoutPayload, money } from "@/modules/commerce/safety";
import { useAuthStore } from "@/stores/auth";
import { useCheckoutStore } from "@/stores/checkout";
import { gatewayImage } from "@/modules/commerce/presentation";
import PageHeader from "@/components/PageHeader.vue";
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
const intent = ref<"online" | "balance" | "credit">("online");
const draftQuantity = ref<Record<number, number>>({});
const errorCode = ref(0);
const checkoutDisabled = computed(
  () =>
    busy.value ||
    loading.value ||
    !terms.value ||
    (auth.isAuthenticated && !auth.can("orders")),
);
function syncDrafts() {
  draftQuantity.value = Object.fromEntries(
    (cart.value?.items ?? []).map((item) => [item.position, item.qty]),
  );
  if (!cart.value?.finance || !auth.can("invoices")) intent.value = "online";
  else if (
    intent.value === "credit" &&
    (!cart.value.finance.credit_enabled ||
      Number(cart.value.finance.credit_balance) < Number(cart.value.total))
  )
    intent.value = "online";
}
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
  errorCode.value = 0;
  terms.value = false;
  try {
    cart.value = (await commerce.cart()).data;
    syncDrafts();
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
  errorCode.value = 0;
  terms.value = false;
  try {
    cart.value = (await action()).data;
    syncDrafts();
  } catch (failure) {
    error.value = errorMessage(failure);
    cart.value = null;
  } finally {
    busy.value = false;
  }
}
async function remove(position: number) {
  if (busy.value || loading.value || !cart.value) return;
  const revision = cart.value.revision;
  if (
    await confirmAction({
      title: "移除购物车商品",
      message: `确认移除“${cart.value?.items.find((item) => item.position === position)?.productsname || "所选商品"}”？`,
      detail: "仅移除本次购物车中的选项，不影响已购买的服务。",
      confirmLabel: "移除商品",
      tone: "danger",
    })
  )
    if (revision === cart.value?.revision && !busy.value && !loading.value)
      await mutate(() => commerce.remove(position));
}
async function quantity(position: number) {
  const value = Number(draftQuantity.value[position]);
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
    checkout.capture(result.data, result.status, intent.value);
    if (checkout.receipt?.invoiceId && auth.can("invoices"))
      await router.push(`/payment/${checkout.receipt.invoiceId}`);
    else if (checkout.receipt?.hostIds.length === 1 && auth.can("products"))
      await router.push(`/services/${checkout.receipt.hostIds[0]}`);
    else await router.push("/checkout/complete");
  } catch (failure) {
    error.value = errorMessage(failure);
    errorCode.value = failure instanceof ApiError ? failure.status : 0;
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
  <section class="cart-page">
    <PageHeader title="购物车" />
    <p v-if="error" class="commerce-error" role="alert">
      {{ error }}
      <template v-if="auth.can('profile')"
        ><RouterLink v-if="errorCode === 410" to="/verification"
          >去认证</RouterLink
        ><RouterLink v-if="[410, 415].includes(errorCode)" to="/security"
          >去绑定</RouterLink
        ></template
      ><button class="ui-button" :disabled="loading || busy" @click="load">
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
        <section class="cart-panel cart-order">
          <header><h2>支付订单</h2></header>
          <div class="cart-panel-body">
            <div class="cart-account">
              <dl v-if="auth.isAuthenticated" class="account-details">
                <dt>姓名</dt>
                <dd>
                  {{
                    cart.account?.username || auth.user?.username || "当前账户"
                  }}
                </dd>
                <template v-if="cart.account?.phonenumber"
                  ><dt>电话</dt>
                  <dd>{{ cart.account.phonenumber }}</dd></template
                ><template v-if="cart.account?.email"
                  ><dt>邮箱</dt>
                  <dd>{{ cart.account.email }}</dd></template
                ><template v-if="cart.account?.address"
                  ><dt>地址</dt>
                  <dd>{{ cart.account.address }}</dd></template
                >
              </dl>
              <div v-else class="cart-authentication">
                <p>登录已有账户，或注册后完成订购。</p>
                <div class="cart-auth-actions">
                  <RouterLink
                    class="ui-button ui-button--primary"
                    :to="{
                      path: '/login',
                      query: { redirect: '/client/cart' },
                    }"
                    >登录</RouterLink
                  ><RouterLink
                    v-if="auth.bootstrap?.features.registration !== false"
                    class="ui-button"
                    :to="{
                      path: '/register',
                      query: { redirect: '/client/cart' },
                    }"
                    >注册新账户</RouterLink
                  >
                </div>
              </div>
            </div>
            <div class="cart-notes">
              <label for="order-notes">客户备注</label
              ><input
                id="order-notes"
                v-model="notes"
                type="text"
                class="ui-input"
                placeholder="选填，请先和商家协商一致"
                maxlength="200"
              />
            </div>
            <div class="cart-payment">
              <p class="cart-section-label">支付方式</p>
              <div
                v-if="cart.finance && auth.can('invoices')"
                class="cart-finance-options"
              >
                <label v-if="Number(cart.finance.balance) > 0"
                  ><input
                    v-model="intent"
                    type="radio"
                    name="payment-intent"
                    value="balance"
                    :disabled="busy || loading"
                  /><span>使用余额支付</span
                  ><strong>{{
                    money(cart.finance.balance, cart.currency)
                  }}</strong></label
                ><label
                  v-if="
                    cart.finance.credit_enabled &&
                    Number(cart.finance.credit_balance) >= Number(cart.total)
                  "
                  ><input
                    v-model="intent"
                    type="radio"
                    name="payment-intent"
                    value="credit"
                    :disabled="busy || loading"
                  /><span>使用信用额支付</span
                  ><strong>{{
                    money(cart.finance.credit_balance, cart.currency)
                  }}</strong></label
                ><label v-if="cart.gateways.length"
                  ><input
                    v-model="intent"
                    type="radio"
                    name="payment-intent"
                    value="online"
                    :disabled="busy || loading"
                  /><span>在线支付</span></label
                >
              </div>
              <div class="cart-gateways">
                <label
                  v-for="gateway in cart.gateways"
                  :key="gateway.name"
                  :class="[
                    'cart-gateway',
                    { active: payment === gateway.name && intent === 'online' },
                  ]"
                  ><input
                    v-model="payment"
                    type="radio"
                    name="gateway"
                    :value="gateway.name"
                    :disabled="busy || loading"
                    @change="intent = 'online'"
                  /><img
                    v-if="gatewayImage(gateway.author_url)"
                    :src="gatewayImage(gateway.author_url)"
                    :alt="gateway.title"
                  /><span v-else>{{ gateway.title }}</span></label
                >
              </div>
              <p
                v-if="cart.finance && intent !== 'online'"
                class="commerce-muted"
              >
                订单创建后，请在账单页确认{{
                  intent === "balance" ? "余额" : "信用额"
                }}支付。
              </p>
              <p
                v-if="!cart.gateways.length && !cart.finance"
                class="commerce-muted"
              >
                请提交订单后联系主账号或财务完成付款。
              </p>
              <form
                v-if="!cart.promotion"
                class="cart-promo"
                @submit.prevent="mutate(() => commerce.promotion(promo))"
              >
                <label for="promotion">优惠码</label>
                <div>
                  <input
                    id="promotion"
                    v-model="promo"
                    class="ui-input"
                    autocomplete="off"
                    placeholder="优惠码"
                    maxlength="128"
                    :disabled="busy || loading"
                  /><button
                    class="ui-button ui-button--primary"
                    :disabled="!promo || busy || loading"
                  >
                    应用
                  </button>
                </div>
              </form>
              <div v-else class="cart-promo-applied">
                <span>{{
                  cart.promotion.promo_desc || cart.promotion.promo
                }}</span
                ><button
                  class="ui-button ui-button--ghost"
                  :disabled="busy || loading"
                  @click="mutate(commerce.removePromotion)"
                >
                  移除
                </button>
              </div>
              <p v-if="cart.promotion_error" class="commerce-error">
                {{ cart.promotion_error }}
              </p>
            </div>
          </div>
        </section>
      </div>
      <aside class="cart-panel cart-summary">
        <header><h2>已选购产品</h2></header>
        <p v-if="cart.raw_count > cart.items.length" class="commerce-notice">
          部分商品已不可用，本次仅结算下列有效商品。
        </p>
        <div class="cart-items-scroll">
          <article
            v-for="item in cart.items"
            :key="item.position"
            class="cart-item"
          >
            <div class="cart-item-heading">
              <strong>{{ item.productsname }}</strong>
              <div class="cart-item-actions">
                <RouterLink
                  :to="`/catalog/${item.productid}/configure?position=${item.position}`"
                  class="cart-icon"
                  :aria-label="`编辑 ${item.productsname}`"
                  ><Pencil :size="15" /></RouterLink
                ><button
                  class="cart-icon"
                  :disabled="busy || loading"
                  :aria-label="`移除 ${item.productsname}`"
                  @click="remove(item.position)"
                >
                  <Trash2 :size="15" />
                </button>
              </div>
            </div>
            <form
              v-if="item.allow_qty"
              class="cart-quantity"
              @submit.prevent="quantity(item.position)"
            >
              <label :for="`cart-qty-${item.position}`">数量</label
              ><input
                :id="`cart-qty-${item.position}`"
                v-model.number="draftQuantity[item.position]"
                class="ui-input"
                type="number"
                min="1"
                :disabled="busy || loading"
                required
              /><button
                class="ui-button"
                :disabled="
                  busy || loading || draftQuantity[item.position] === item.qty
                "
              >
                更新
              </button>
            </form>
            <p class="commerce-muted">
              {{ item.billingcycle_desc || item.billingcycle }}
            </p>
            <details
              v-if="item.configuration?.length || item.host"
              class="cart-configuration"
            >
              <summary>{{ item.host || "配置详情" }}</summary>
              <dl>
                <template
                  v-for="(entry, index) in item.configuration"
                  :key="index"
                  ><dt>{{ entry.label }}</dt>
                  <dd>{{ entry.value }}</dd></template
                >
              </dl>
            </details>
            <dl class="cart-line-prices">
              <template v-if="Number(item.saleproducts) > 0"
                ><dt>价格</dt>
                <dd>
                  {{
                    money(
                      Number(item.product_pricing) * Number(item.qty),
                      cart.currency,
                    )
                  }}
                </dd>
                <dt>客户优惠</dt>
                <dd>
                  −{{ money(item.saleproducts, cart.currency) }}
                </dd></template
              >
              <dt>
                小计 <small>× {{ item.qty }}</small>
              </dt>
              <dd>
                <strong>{{
                  money(
                    Number(item.pricing ?? 0) + Number(item.setup_pricing ?? 0),
                    cart.currency,
                  )
                }}</strong>
              </dd>
              <template v-if="Number(item.setup_pricing) > 0"
                ><dt>其中初装费</dt>
                <dd>
                  {{ money(item.setup_pricing, cart.currency) }}
                </dd></template
              >
            </dl>
          </article>
        </div>
        <div class="cart-checkout">
          <div class="cart-summary-total">
            <span>总计：</span>
            <div>
              <small>共 {{ count }} 件</small
              ><strong>{{ money(cart.total, cart.currency) }}</strong>
            </div>
          </div>
          <label class="cart-terms"
            ><input
              id="cart-terms"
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
            :disabled="checkoutDisabled"
            @click="checkout"
          >
            {{
              busy
                ? "正在处理…"
                : auth.isAuthenticated
                  ? "立即结算"
                  : "登录并结算"
            }}<ArrowRight :size="16" />
          </button>
          <RouterLink class="cart-continue" to="/catalog"
            ><ArrowLeft :size="14" />继续选购</RouterLink
          >
        </div>
      </aside>
      <div class="cart-mobile-total">
        <div>
          <small>共 {{ count }} 件</small
          ><strong>{{ money(cart.total, cart.currency) }}</strong
          ><label
            ><input
              v-model="terms"
              type="checkbox"
              :disabled="busy || loading"
            />同意<a :href="termsUrl" target="_blank" rel="noopener noreferrer"
              >服务条款</a
            ></label
          >
        </div>
        <button
          class="ui-button ui-button--primary"
          :disabled="checkoutDisabled"
          @click="checkout"
        >
          {{
            busy ? "处理中…" : auth.isAuthenticated ? "立即结算" : "登录并结算"
          }}
        </button>
      </div>
    </div>
    <div v-else-if="cart && !loading" class="commerce-empty">
      <ShoppingBag :size="48" />
      <h2>购物车为空</h2>
      <p>选择适合您的产品，开始订购。</p>
      <RouterLink class="ui-button ui-button--primary" to="/catalog"
        >选购产品</RouterLink
      >
    </div>
  </section>
</template>
<style scoped>
.cart-layout {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(300px, 1fr);
  gap: 24px;
  align-items: start;
}
.cart-main {
  display: grid;
  gap: 20px;
}
.cart-panel {
  background: var(--color-surface);
  border-radius: var(--radius-panel);
  min-width: 0;
  box-shadow: 0 3px 10px var(--color-shadow);
  overflow: hidden;
}
.cart-panel > header {
  padding: 20px;
  border-bottom: 1px solid var(--border);
}
.cart-panel h2 {
  margin: 0;
  border-left: 3px solid var(--brand);
  padding-left: 14px;
  color: var(--color-text-strong);
  font-size: 16px;
  font-weight: 700;
}
.cart-continue {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  margin-top: 12px;
  color: var(--text-secondary);
  font-size: 12px;
}
.cart-panel-body {
  padding: 20px;
}
.account-details {
  display: grid;
  grid-template-columns: 60px 1fr;
  gap: 12px;
  margin: 0;
}
.account-details dt {
  color: var(--text-secondary);
}
.account-details dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.cart-authentication p {
  margin: 0 0 16px;
}
.cart-auth-actions {
  display: flex;
  gap: 12px;
}
.cart-finance-options {
  display: grid;
  gap: 16px;
  margin-bottom: 24px;
}
.cart-finance-options label {
  display: flex;
  align-items: center;
  gap: 8px;
}
.cart-finance-options strong {
  color: var(--brand);
  margin-left: 16px;
}
.cart-gateways {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 20px;
}
.cart-gateway {
  position: relative;
  min-height: 60px;
  padding: 12px 8px;
  border: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  text-align: center;
}
.cart-gateway.active {
  border-color: var(--brand);
  background: var(--brand-soft);
}
.cart-gateway input {
  position: absolute;
  opacity: 0;
  width: 1px;
  height: 1px;
}
.cart-gateway:focus-within {
  outline: 2px solid var(--color-focus-ring);
}
.cart-gateway img {
  max-width: 100%;
  height: 28px;
  object-fit: contain;
}
.cart-promo {
  margin-top: 48px;
}
.cart-promo label {
  display: block;
  margin-bottom: 12px;
}
.cart-promo > div {
  display: flex;
}
.cart-promo .ui-input {
  flex: 1;
  min-width: 0;
  width: 0;
  border-radius: 0;
  height: 40px;
}
.cart-promo .ui-button {
  flex-shrink: 0;
  white-space: nowrap;
  border-radius: 0;
  height: 40px;
}
.cart-promo-applied {
  display: flex;
  align-items: center;
  gap: 16px;
}
.cart-notes {
  margin-top: 16px;
}
.cart-notes label {
  display: block;
  color: var(--color-text-muted);
  font-size: 13px;
  margin-bottom: 12px;
}
.cart-notes input {
  width: 50%;
  height: 40px;
  min-height: 40px;
  border-radius: 0;
}
.cart-section-label {
  font-size: 13px;
  margin: 48px 0 16px;
}
.cart-items-scroll {
  max-height: 50vh;
  overflow: auto;
  padding: 0 20px;
}
.cart-item {
  padding: 20px 0;
  border-bottom: 1px solid var(--border);
}
.cart-item:last-child {
  border: 0;
}
.cart-item-heading {
  display: flex;
  gap: 8px;
  align-items: flex-start;
  justify-content: space-between;
}
.cart-item-heading strong {
  font-size: 13px;
  overflow-wrap: anywhere;
}
.cart-item-actions {
  display: flex;
  gap: 8px;
}
.cart-icon {
  border: 0;
  background: transparent;
  padding: 2px;
  display: grid;
  place-items: center;
  color: var(--text-secondary);
  cursor: pointer;
}
.cart-icon:hover {
  color: var(--brand);
}
.cart-quantity {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 12px;
}
.cart-quantity label {
  font-size: 12px;
  color: var(--text-secondary);
}
.cart-quantity input {
  width: 70px;
  height: 33px;
  min-height: 33px;
  padding: 4px 6px;
  border-radius: var(--radius-sm);
}
.cart-quantity button {
  min-height: 33px;
  padding: 4px 8px;
  font-size: 12px;
  background: var(--color-neutral-subtle);
}
.cart-configuration {
  font-size: 12px;
  margin: 12px 0;
}
.cart-configuration summary {
  cursor: pointer;
  color: var(--text-secondary);
}
.cart-configuration dl {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 6px 10px;
}
.cart-configuration dd {
  margin: 0;
  overflow-wrap: anywhere;
}
.cart-configuration dt {
  color: var(--text-secondary);
}
.cart-line-prices {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 8px;
  font-size: 12px;
  margin: 16px 0 0;
}
.cart-line-prices dd {
  margin: 0;
  text-align: right;
}
.cart-line-prices strong {
  font-size: 18px;
  color: var(--color-text-strong);
}
.cart-line-prices dt small {
  color: var(--text-secondary);
}
.cart-checkout {
  border-top: 13px solid var(--color-background);
  padding: 20px;
}
.cart-summary-total {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}
.cart-summary-total small {
  color: var(--text-secondary);
}
.cart-summary-total strong {
  color: var(--brand);
  font-size: 18px;
  margin-left: 10px;
}
.cart-terms {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  margin-bottom: 12px;
}
.cart-terms input {
  margin: 0;
}
.cart-terms a {
  color: var(--brand);
}
.cart-submit {
  width: 100%;
  justify-content: center;
}
.commerce-notice {
  padding: 12px 20px;
  color: var(--color-warning);
}
.commerce-muted {
  color: var(--text-secondary);
}
.commerce-error {
  color: var(--danger);
}
.commerce-error a {
  margin: 0 6px;
}
.commerce-empty {
  text-align: center;
  padding: 64px 16px;
}
.commerce-empty svg {
  color: var(--brand);
}
.cart-mobile-total {
  display: none;
}
@media (max-width: 767px) {
  .cart-layout {
    grid-template-columns: 1fr;
  }
  .cart-items-scroll {
    max-height: none;
  }
}
@media (max-width: 767px) {
  .cart-notes input {
    width: 100%;
  }
  .cart-page {
    padding-bottom: calc(80px + env(safe-area-inset-bottom));
  }
  .cart-gateways {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .cart-mobile-total {
    position: fixed;
    inset: auto 0 0;
    z-index: 35;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    min-height: 80px;
    padding: 10px 16px calc(10px + env(safe-area-inset-bottom));
    background: var(--color-surface);
    box-shadow: 0 -3px 12px var(--color-shadow);
  }
  .cart-mobile-total > div {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
  }
  .cart-mobile-total strong {
    color: var(--brand);
    font-size: 18px;
  }
  .cart-mobile-total small {
    color: var(--text-secondary);
    font-size: 12px;
  }
  .cart-mobile-total label {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 4px;
    font-size: 11px;
  }
  .cart-mobile-total label input {
    margin: 0;
  }
  .cart-mobile-total a {
    color: var(--brand);
  }
  .cart-mobile-total > button {
    flex-shrink: 0;
    min-height: 42px;
  }
  .cart-checkout {
    display: none;
  }
}
</style>
