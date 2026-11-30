<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { ArrowLeft, Eye, EyeOff, Dices, ShoppingCart } from "@lucide/vue";
import { commerce } from "@/api/commerce";
import type { Configuration, ConfigOption, Quote } from "@/api/commerce";
import { errorMessage } from "@/api/http";
import {
  allowedChoices,
  isQuantity,
  LatestRequest,
  money,
} from "@/modules/commerce/safety";
import PageHeader from "@/components/PageHeader.vue";
import RichText from "@/components/RichText.vue";
import CommerceOptionField from "@/components/CommerceOptionField.vue";
import {
  generatePassword,
  passwordError,
  passwordPolicy,
  quantityError,
} from "@/modules/commerce/presentation";
const route = useRoute(),
  router = useRouter();
const data = ref<Configuration | null>(null),
  quote = ref<Quote | null>(null);
const error = ref(""),
  loading = ref(false),
  submitting = ref(false),
  quoting = ref(false);
const cycle = ref(""),
  qty = ref(1),
  hostname = ref(""),
  password = ref("");
const showPassword = ref(false),
  passwordTouched = ref(false);
const passwordIssue = computed(() =>
  data.value?.product.password.show
    ? passwordError(password.value, data.value.product.password.rules)
    : "",
);
const quantityIssues = computed(() =>
  visibleOptions.value
    .filter(isQuantity)
    .some((option) => Boolean(quantityError(option, options.value[option.id]))),
);
const options = ref<Record<string, string | number>>({}),
  custom = ref<Record<string, string | number>>({});
const quoteTask = new LatestRequest(),
  loadTask = new LatestRequest();
let timer: ReturnType<typeof setTimeout> | undefined;
const editing = computed(() =>
  typeof route.query.position === "string" && /^\d+$/.test(route.query.position)
    ? Number(route.query.position)
    : null,
);
const productId = computed(() => Number(route.params.id));
const canBuy = computed(() =>
  Boolean(
    data.value?.capabilities.configuration &&
    quote.value &&
    !loading.value &&
    !quoting.value &&
    !submitting.value &&
    !passwordIssue.value &&
    !quantityIssues.value &&
    (!data.value.product.stock_control ||
      data.value.product.stock >= qty.value),
  ),
);
const choices = (option: ConfigOption) =>
  allowedChoices(
    option,
    data.value?.options ?? [],
    data.value?.rules ?? [],
    options.value,
  );
const visibleOptions = computed(() =>
  (data.value?.options ?? []).filter(
    (option) =>
      Number(option.option_type) !== 20 ||
      !Number(option.linkage_pid) ||
      choices(option).length > 0,
  ),
);
function initial(option: ConfigOption): string | number {
  return isQuantity(option)
    ? Number(option.qty_minimum ?? 0)
    : Number(option.option_type) === 3
      ? ""
      : (choices(option)[0]?.id ?? "");
}
async function load() {
  quoteTask.invalidate();
  clearTimeout(timer);
  data.value = null;
  showPassword.value = false;
  passwordTouched.value = false;
  quote.value = null;
  error.value = "";
  loading.value = true;
  try {
    await loadTask.run(
      () =>
        editing.value === null
          ? commerce.configuration(productId.value)
          : commerce.editPage(editing.value),
      (result) => {
        data.value = result.data;
        const saved = result.data.values;
        options.value = { ...(saved?.configoptions ?? {}) };
        result.data.options.forEach((option) => {
          if (!(option.id in options.value))
            options.value[option.id] = initial(option);
        });
        custom.value = { ...(saved?.customfield ?? {}) };
        qty.value = saved?.qty ?? 1;
        hostname.value = saved?.host ?? result.data.product.hostname.value;
        password.value = saved?.password ?? result.data.product.password.value;
        cycle.value = result.data.billingcycle;
      },
    );
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    loading.value = false;
    scheduleQuote();
  }
}
function reconcile() {
  for (let pass = 0; pass < (data.value?.options.length ?? 0); pass++) {
    let changed = false;
    for (const option of data.value?.options ?? []) {
      if (isQuantity(option) || Number(option.option_type) === 3) continue;
      const list = choices(option);
      if (
        !list.some(
          (choice) => String(choice.id) === String(options.value[option.id]),
        )
      ) {
        const value = list[0]?.id ?? "";
        if (options.value[option.id] !== value) {
          options.value[option.id] = value;
          changed = true;
        }
      }
    }
    if (!changed) break;
  }
}
function selection() {
  return Object.fromEntries(
    visibleOptions.value.map((option) => [
      option.id,
      options.value[option.id] ?? initial(option),
    ]),
  );
}
function scheduleQuote() {
  clearTimeout(timer);
  quoteTask.invalidate();
  quote.value = null;
  if (!data.value?.capabilities.configuration || !cycle.value || loading.value)
    return;
  reconcile();
  if (quantityIssues.value) {
    quoting.value = false;
    return;
  }
  quoting.value = true;
  timer = setTimeout(async () => {
    try {
      await quoteTask.run(
        (signal) =>
          commerce.quote(
            data.value?.product.id ?? productId.value,
            {
              billingcycle: cycle.value,
              configoption: selection(),
              qty: qty.value,
            },
            signal,
          ),
        (result) => {
          quote.value = result.data;
          error.value = "";
        },
      );
    } catch (failure) {
      error.value = errorMessage(failure);
    } finally {
      quoting.value = false;
    }
  }, 250);
}
async function submit() {
  if (!canBuy.value || !data.value) return;
  submitting.value = true;
  error.value = "";
  const body = {
    pid: data.value.product.id,
    billingcycle: cycle.value,
    configoption: selection(),
    customfield: custom.value,
    qty: qty.value,
    host: hostname.value,
    password: password.value,
    os: data.value.values?.os ?? {},
    hostid: data.value.values?.hostid ?? 0,
  };
  try {
    if (editing.value !== null) await commerce.edit(editing.value, body);
    else await commerce.add(body);
    await router.push("/cart");
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    submitting.value = false;
  }
}
watch(() => [route.params.id, route.query.position], load, { immediate: true });
watch([cycle, qty, options], scheduleQuote, { deep: true });
onBeforeUnmount(() => {
  quoteTask.invalidate();
  loadTask.invalidate();
  clearTimeout(timer);
});
</script>
<template>
  <section class="configuration-page">
    <PageHeader :title="data?.product.name || '配置产品'" />
    <p v-if="error" role="alert" class="commerce-error">{{ error }}</p>
    <p v-if="loading" role="status">正在加载产品配置…</p>
    <form
      v-if="data"
      id="product-configuration"
      class="configuration-layout"
      @submit.prevent="submit"
    >
      <div class="configuration-main">
        <header class="configuration-heading">
          <h1>{{ data.product.name }}</h1>
        </header>
        <div class="configuration-body">
          <RichText
            v-if="data.product.description"
            class="configuration-description"
            :html="data.product.description"
          />
          <div
            v-for="option in visibleOptions"
            :key="option.id"
            class="configuration-field"
          >
            <label :for="`configuration-${option.id}`"
              >{{ option.option_name
              }}<small v-if="option.notes">{{ option.notes }}</small></label
            >
            <CommerceOptionField
              :option="option"
              :choices="choices(option)"
              :model-value="options[option.id] ?? initial(option)"
              @update:model-value="options[option.id] = $event"
            />
          </div>
          <p v-if="!visibleOptions.length" class="commerce-muted">
            此产品使用预设配置，无需额外选配。
          </p>
          <div
            v-for="field in data.custom_fields"
            :key="field.id"
            class="configuration-field"
          >
            <label :for="`custom-${field.id}`"
              >{{ field.fieldname
              }}<span v-if="field.required" class="commerce-error"> *</span
              ><small v-if="field.description">{{
                field.description
              }}</small></label
            >
            <textarea
              v-if="field.fieldtype === 'textarea'"
              v-model="custom[field.id]"
              :id="`custom-${field.id}`"
              class="ui-input"
              :required="Boolean(field.required)"
            />
            <select
              v-else-if="field.fieldtype === 'dropdown'"
              v-model="custom[field.id]"
              :id="`custom-${field.id}`"
              class="ui-input"
              :required="Boolean(field.required)"
            >
              <option value="">请选择</option>
              <option
                v-for="value in String(field.fieldoptions ?? '').split(',')"
                :key="value"
              >
                {{ value }}
              </option>
            </select>
            <input
              v-else-if="field.fieldtype === 'tickbox'"
              v-model="custom[field.id]"
              :id="`custom-${field.id}`"
              type="checkbox"
              true-value="on"
              false-value=""
              :required="Boolean(field.required)"
            />
            <input
              v-else
              v-model="custom[field.id]"
              :id="`custom-${field.id}`"
              class="ui-input"
              :type="field.fieldtype === 'password' ? 'password' : 'text'"
              :required="Boolean(field.required)"
            />
          </div>
          <div class="configuration-field">
            <label>付款周期</label>
            <div class="configuration-cycles">
              <label
                v-for="item in data.cycles"
                :key="item.billingcycle"
                :class="[
                  'cycle-choice',
                  { selected: cycle === item.billingcycle },
                ]"
                ><input
                  v-model="cycle"
                  type="radio"
                  name="billingcycle"
                  :value="item.billingcycle"
                /><span>{{ item.billingcycle_zh }}</span
                ><span v-if="item.cycle_discount" class="cycle-discount"
                  >{{ item.cycle_discount }}折</span
                ></label
              >
            </div>
          </div>
          <p v-if="!data.cycles.length" role="alert" class="commerce-error">
            此商品暂未配置有效价格，请联系支持。
          </p>
          <div v-if="data.product.hostname.show" class="configuration-field">
            <label for="hostname">主机名</label
            ><input
              id="hostname"
              v-model="hostname"
              class="ui-input"
              readonly
              maxlength="253"
              required
            />
          </div>
          <div v-if="data.product.password.show" class="configuration-field">
            <label for="host-password">管理密码</label>
            <div>
              <div class="configuration-password">
                <input
                  id="host-password"
                  v-model="password"
                  :type="showPassword ? 'text' : 'password'"
                  class="ui-input"
                  autocomplete="new-password"
                  maxlength="20"
                  minlength="6"
                  :aria-invalid="passwordTouched && Boolean(passwordIssue)"
                  @blur="passwordTouched = true"
                  required
                /><button
                  type="button"
                  class="password-tool"
                  :aria-label="showPassword ? '隐藏密码' : '显示密码'"
                  @click="showPassword = !showPassword"
                >
                  <EyeOff v-if="showPassword" :size="20" /><Eye
                    v-else
                    :size="20"
                  /></button
                ><button
                  type="button"
                  class="password-tool"
                  aria-label="生成随机密码"
                  @click="
                    password = generatePassword(data.product.password.rules);
                    passwordTouched = true;
                  "
                >
                  <Dices :size="20" />
                </button>
              </div>
              <small class="commerce-muted">{{
                passwordPolicy(data.product.password.rules)
              }}</small>
              <p
                v-if="passwordTouched && passwordIssue"
                class="commerce-error"
                role="alert"
              >
                {{ passwordIssue }}
              </p>
            </div>
          </div>
        </div>
      </div>
      <aside class="configuration-summary">
        <div
          class="configuration-summary-banner"
          :style="{
            backgroundImage:
              'url(/themes/cart/qrccart/assets/img/home_banner_bg3.png)',
          }"
        >
          <h2>配置您的产品</h2>
          <p>请选择您需要的配置信息</p>
        </div>
        <div class="configuration-summary-body">
          <h3>{{ data.product.name }}</h3>
          <table v-if="quote" class="configuration-price-table">
            <caption class="sr-only">
              配置费用明细
            </caption>
            <tbody>
              <tr>
                <td>产品价格</td>
                <td>
                  {{ money(quote.details.product_price, data.currency)
                  }}<small v-if="Number(quote.details.product_setup_fee)">
                    +
                    {{ money(quote.details.product_setup_fee, data.currency) }}
                    初装费</small
                  >
                </td>
              </tr>
              <tr v-for="(item, index) in quote.details.child" :key="index">
                <td>
                  {{ item.option_name }}：<span>{{
                    item.qty || item.suboption_name
                  }}</span>
                </td>
                <td>
                  {{ money(item.suboption_price, data.currency)
                  }}<small v-if="Number(item.suboption_setup_fee)">
                    +
                    {{ money(item.suboption_setup_fee, data.currency) }}
                    初装费</small
                  >
                </td>
              </tr>
              <tr
                v-if="Number(quote.total) > Number(quote.sale_total)"
                class="price-divider"
              >
                <td>折前金额</td>
                <td>{{ money(quote.total, quote.currency) }}</td>
              </tr>
              <tr v-if="Number(quote.total) > Number(quote.sale_total)">
                <td>客户优惠</td>
                <td>
                  −{{
                    money(
                      Number(quote.total) - Number(quote.sale_total),
                      quote.currency,
                    )
                  }}
                </td>
              </tr>
            </tbody>
          </table>
          <label
            v-if="data.product.allow_quantity"
            class="configuration-quantity"
            >购买数量<input
              v-model.number="qty"
              class="ui-input"
              type="number"
              min="1"
              :max="data.product.stock_control ? data.product.stock : 10000"
              required
          /></label>
          <div class="configuration-price">
            <span>总计</span
            ><strong>{{
              quoting
                ? "计价中…"
                : quote
                  ? money(quote.sale_total, quote.currency)
                  : "请选择配置"
            }}</strong
            ><small v-if="quote && Number(quote.setup_fee)"
              >含初装费 {{ money(quote.setup_fee, quote.currency) }}</small
            >
          </div>
          <button
            class="ui-button ui-button--primary configuration-buy"
            :disabled="!canBuy"
            type="submit"
          >
            <ShoppingCart :size="16" />{{
              submitting
                ? "正在保存…"
                : editing !== null
                  ? "保存配置"
                  : "加入购物车"
            }}
          </button>
        </div>
        <RouterLink class="configuration-return" to="/catalog"
          ><ArrowLeft :size="14" />返回产品目录</RouterLink
        >
      </aside>
      <div class="configuration-mobile-total">
        <div>
          <span>总计：</span
          ><strong>{{
            quoting
              ? "计价中…"
              : quote
                ? money(quote.sale_total, quote.currency)
                : "请选择配置"
          }}</strong>
        </div>
        <button
          class="ui-button ui-button--primary"
          :disabled="!canBuy"
          type="submit"
        >
          <ShoppingCart :size="16" />{{
            submitting
              ? "保存中…"
              : editing !== null
                ? "保存配置"
                : "加入购物车"
          }}
        </button>
      </div>
    </form>
  </section>
</template>
<style scoped>
.configuration-back {
  display: flex;
  justify-content: flex-end;
  margin-bottom: 16px;
}
.configuration-layout {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(280px, 1fr);
  gap: 24px;
  align-items: start;
}
.configuration-main,
.configuration-summary {
  min-width: 0;
  background: var(--color-surface);
  border-radius: var(--radius-panel);
  box-shadow: 0 3px 10px var(--color-shadow);
}
.configuration-heading {
  padding: 20px;
  border-bottom: 1px solid var(--border);
}
.configuration-heading h1 {
  margin: 0;
  border-left: 3px solid var(--brand);
  padding-left: 14px;
  font-size: 16px;
  font-weight: 700;
  color: var(--color-text-strong);
}
.configuration-body {
  padding: 24px 20px;
}
.configuration-description {
  color: var(--text-secondary);
  margin-bottom: 20px;
}
.configuration-field {
  display: grid;
  grid-template-columns: minmax(85px, 16.666%) minmax(0, 1fr);
  gap: 12px;
  margin-bottom: 20px;
  align-items: start;
}
.configuration-field > label {
  padding-top: 8px;
  color: var(--text-primary);
}
.configuration-field > label small {
  display: block;
  font-size: 12px;
  color: var(--text-secondary);
  margin-top: 4px;
}
.configuration-field > .ui-input {
  max-width: 400px;
}
.configuration-cycles {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.cycle-choice {
  display: flex;
  align-items: center;
  position: relative;
  min-height: 36px;
  padding: 8px 14px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  cursor: pointer;
}
.cycle-choice.selected {
  color: var(--brand);
  border-color: var(--brand);
  background: var(--brand-soft);
}
.cycle-choice input {
  opacity: 0;
  position: absolute;
  width: 1px;
  height: 1px;
}
.cycle-choice:focus-within {
  outline: 2px solid var(--color-focus-ring);
}
.cycle-discount {
  font-size: 10px;
  padding: 1px 4px;
  margin-left: 8px;
  background: var(--color-warning-subtle);
  color: var(--color-warning);
}
.configuration-password {
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: 440px;
  margin-bottom: 6px;
}
.password-tool {
  display: grid;
  place-items: center;
  border: 0;
  background: transparent;
  color: var(--brand);
  padding: 6px;
  cursor: pointer;
}
.configuration-summary {
  overflow: visible;
  background: transparent;
  box-shadow: none;
  border-radius: 0;
}
.configuration-return {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 6px;
  margin-top: 12px;
  color: var(--text-secondary);
  font-size: 12px;
}
.configuration-summary-banner {
  background-color: var(--brand);
  background-repeat: no-repeat;
  background-position: center bottom;
  background-size: cover;
  color: var(--color-on-brand);
  padding: 70px 20px;
  text-align: center;
}
.configuration-summary-banner h2 {
  color: var(--color-on-brand);
  font-size: 40px;
  line-height: 60px;
  font-weight: 400;
  margin: 0 0 8px;
}
.configuration-summary-banner p {
  color: var(--color-on-brand);
  font-size: 16px;
  line-height: 24px;
  margin: 0 0 16px;
}
.configuration-summary-body {
  padding: 20px;
  margin-top: 24px;
  background: var(--color-surface);
  border-radius: var(--radius-panel);
  box-shadow: 0 3px 10px var(--color-shadow);
}
.configuration-summary h3 {
  font-size: 16px;
  font-weight: 600;
  margin: 0 0 16px;
}
.configuration-price-table {
  border-collapse: collapse;
  width: 100%;
  font-size: 12px;
}
.configuration-price-table td {
  padding: 5px;
  vertical-align: top;
  overflow-wrap: anywhere;
}
.configuration-price-table td:first-child {
  color: var(--text-secondary);
}
.configuration-price-table td:last-child {
  text-align: right;
  min-width: 90px;
}
.configuration-price-table small {
  display: block;
  font-size: 11px;
}
.price-divider td {
  border-top: 1px solid var(--border);
  padding-top: 14px;
}
.configuration-quantity {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: 20px;
}
.configuration-quantity input {
  width: 85px;
}
.configuration-price {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 8px;
  border-top: 1px solid var(--border);
  padding-top: 16px;
  margin: 16px 0;
}
.configuration-price strong {
  color: var(--color-text-strong);
  font-size: 20px;
}
.configuration-price small {
  width: 100%;
  text-align: right;
  color: var(--text-secondary);
}
.configuration-buy {
  margin-top: 20px;
  margin-left: auto;
  display: flex;
}
.configuration-mobile-total {
  display: none;
}
.commerce-muted {
  color: var(--text-secondary);
}
.commerce-error {
  color: var(--danger);
}
@media (max-width: 995px) {
  .configuration-summary-banner {
    display: none;
  }
}
@media (max-width: 1199px) {
  .configuration-layout {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 767px) {
  .configuration-page {
    padding-bottom: calc(64px + env(safe-area-inset-bottom));
  }
  .configuration-field {
    grid-template-columns: 1fr;
    gap: 6px;
  }
  .configuration-field > label {
    padding: 0;
  }
  .configuration-body {
    padding: 20px 16px;
  }
  .configuration-buy,
  .configuration-price {
    display: none;
  }
  .configuration-mobile-total {
    position: fixed;
    inset: auto 0 0;
    display: flex;
    height: calc(64px + env(safe-area-inset-bottom));
    padding: 8px 16px calc(8px + env(safe-area-inset-bottom));
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    background: var(--color-surface);
    box-shadow: 0 -3px 12px var(--color-shadow);
    z-index: 35;
  }
  .configuration-mobile-total strong {
    color: var(--brand);
    font-size: 18px;
  }
  .configuration-mobile-total .ui-button {
    min-height: 40px;
  }
}
</style>
