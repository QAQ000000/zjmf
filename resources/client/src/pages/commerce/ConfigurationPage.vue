<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { ArrowLeft, Check, ShoppingCart } from "@lucide/vue";
import { commerce } from "@/api/commerce";
import type { Configuration, ConfigOption, Quote } from "@/api/commerce";
import { errorMessage } from "@/api/http";
import {
  allowedChoices,
  isQuantity,
  LatestRequest,
  money,
} from "@/modules/commerce/safety";
import RichText from "@/components/RichText.vue";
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
  <section>
    <div class="ui-page-title">
      <div>
        <p class="commerce-eyebrow">CONFIGURE YOUR SERVICE</p>
        <h1>{{ data?.product.name || "配置产品" }}</h1>
        <p>按需配置，打造适合您的专属方案</p>
      </div>
      <RouterLink class="ui-button" to="/catalog"
        ><ArrowLeft :size="16" /> 返回产品目录</RouterLink
      >
    </div>
    <p v-if="error" role="alert" class="commerce-error">{{ error }}</p>
    <p v-if="loading" role="status">正在加载产品配置…</p>
    <form v-if="data" class="configuration-layout" @submit.prevent="submit">
      <div class="configuration-main">
        <div class="ui-card configuration-card">
          <h2>{{ data.product.name }}</h2>
          <RichText :html="data.product.description" />
        </div>
        <div class="ui-card configuration-card">
          <h2><span class="configuration-step">1</span> 选择配置</h2>
          <div
            v-for="option in visibleOptions"
            :key="option.id"
            class="configuration-field"
          >
            <label :for="`configuration-${option.id}`"
              >{{ option.option_name
              }}<small v-if="option.notes">{{ option.notes }}</small></label
            >
            <div v-if="isQuantity(option)" class="configuration-range">
              <input
                v-model.number="options[option.id]"
                :id="`configuration-${option.id}`"
                class="ui-input"
                type="number"
                :min="option.qty_minimum ?? 0"
                :max="option.qty_maximum || undefined"
                required
              /><span>{{ option.unit }}</span
              ><input
                v-model.number="options[option.id]"
                :aria-label="`${option.option_name} 滑块`"
                type="range"
                :min="option.qty_minimum ?? 0"
                :max="option.qty_maximum || 100"
              />
            </div>
            <label
              v-else-if="Number(option.option_type) === 3"
              class="configuration-toggle"
              ><input
                v-model="options[option.id]"
                type="checkbox"
                :true-value="choices(option)[0]?.id ?? ''"
                false-value=""
                :id="`configuration-${option.id}`"
              />
              开启 {{ option.option_name }}</label
            >
            <div
              v-else-if="[2, 20].includes(Number(option.option_type))"
              class="configuration-choices"
            >
              <label
                v-for="choice in choices(option)"
                :key="choice.id"
                :class="[
                  'configuration-choice',
                  {
                    selected: String(options[option.id]) === String(choice.id),
                  },
                ]"
                ><input
                  v-model="options[option.id]"
                  type="radio"
                  :name="`config-${option.id}`"
                  :value="choice.id" /><span>{{ choice.label }}</span
                ><Check
                  v-if="String(options[option.id]) === String(choice.id)"
                  :size="14"
              /></label>
            </div>
            <select
              v-else
              v-model="options[option.id]"
              :id="`configuration-${option.id}`"
              class="ui-input"
              required
            >
              <option
                v-for="choice in choices(option)"
                :key="choice.id"
                :value="choice.id"
              >
                {{ choice.label }}
              </option>
            </select>
          </div>
          <p v-if="!visibleOptions.length" class="commerce-muted">
            此产品使用预设配置，无需额外选配。
          </p>
          <div v-if="data.product.hostname.show" class="configuration-field">
            <label for="hostname">主机名</label
            ><input
              v-model="hostname"
              id="hostname"
              class="ui-input"
              maxlength="253"
              required
            />
          </div>
          <div v-if="data.product.password.show" class="configuration-field">
            <label for="host-password">管理密码</label
            ><input
              v-model="password"
              id="host-password"
              class="ui-input"
              type="password"
              autocomplete="new-password"
              maxlength="200"
              required
            />
          </div>
          <div
            v-for="field in data.custom_fields"
            :key="field.id"
            class="configuration-field"
          >
            <label :for="`custom-${field.id}`"
              >{{ field.fieldname }}
              <span v-if="field.required" class="commerce-error">*</span
              ><small v-if="field.description">{{
                field.description
              }}</small></label
            ><textarea
              v-if="field.fieldtype === 'textarea'"
              v-model="custom[field.id]"
              :id="`custom-${field.id}`"
              class="ui-input"
              :required="Boolean(field.required)"
            /><select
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
              </option></select
            ><input
              v-else-if="field.fieldtype === 'tickbox'"
              v-model="custom[field.id]"
              :id="`custom-${field.id}`"
              type="checkbox"
              true-value="on"
              false-value=""
              :required="Boolean(field.required)"
            /><input
              v-else
              v-model="custom[field.id]"
              :id="`custom-${field.id}`"
              class="ui-input"
              :type="field.fieldtype === 'password' ? 'password' : 'text'"
              :required="Boolean(field.required)"
            />
          </div>
        </div>
        <div class="ui-card configuration-card">
          <h2><span class="configuration-step">2</span> 选择付款周期</h2>
          <div class="configuration-cycles">
            <label
              v-for="item in data.cycles"
              :key="item.billingcycle"
              :class="[
                'configuration-choice',
                { selected: cycle === item.billingcycle },
              ]"
              ><input
                v-model="cycle"
                type="radio"
                name="billingcycle"
                :value="item.billingcycle"
              /><span>{{ item.billingcycle_zh }}</span
              ><small>{{ money(item.price, data.currency) }}</small></label
            >
          </div>
          <p v-if="!data.cycles.length" role="alert" class="commerce-error">
            此商品暂未配置有效价格，请联系支持。
          </p>
        </div>
      </div>
      <aside class="ui-card configuration-summary">
        <h2>配置概览</h2>
        <p>{{ data.product.name }}</p>
        <dl v-if="quote">
          <template v-for="(item, index) in quote.details.child" :key="index"
            ><dt>{{ item.option_name }}</dt>
            <dd>{{ item.suboption_name }}</dd></template
          >
        </dl>
        <label v-if="data.product.allow_quantity" class="configuration-quantity"
          >购买数量<input
            v-model.number="qty"
            class="ui-input"
            type="number"
            min="1"
            :max="data.product.stock_control ? data.product.stock : 10000"
            required
        /></label>
        <div class="configuration-price">
          <span>合计</span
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
          class="ui-button ui-button--primary"
          :disabled="!canBuy"
          type="submit"
        >
          <ShoppingCart :size="17" />{{
            submitting
              ? "正在保存…"
              : editing !== null
                ? "保存配置"
                : "加入购物车"
          }}
        </button>
        <p class="commerce-muted">价格与库存以服务端最终确认结果为准</p>
      </aside>
    </form>
  </section>
</template>
<style scoped>
.commerce-eyebrow {
  font-size: 0.65rem;
  letter-spacing: 0.18em;
  color: var(--text-secondary);
  margin: 0 0 0.6rem;
}
.configuration-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 19rem;
  gap: 1.5rem;
  align-items: start;
}
.configuration-main {
  display: grid;
  gap: 1.5rem;
}
.configuration-card {
  padding: 1.7rem;
}
.configuration-card h2,
.configuration-summary h2 {
  font-size: 1.1rem;
  margin: 0 0 1.5rem;
  display: flex;
  align-items: center;
  gap: 0.7rem;
}
.configuration-step {
  width: 1.6rem;
  height: 1.6rem;
  display: inline-grid;
  place-items: center;
  border-radius: 50%;
  background: var(--brand-soft);
  color: var(--brand);
  font-size: 0.8rem;
}
.configuration-field {
  display: grid;
  grid-template-columns: 9rem minmax(0, 1fr);
  gap: 1rem;
  margin: 1.4rem 0;
  align-items: center;
}
.configuration-field > label {
  font-size: 0.85rem;
}
.configuration-field small {
  display: block;
  color: var(--text-secondary);
  font-size: 0.75rem;
  margin-top: 0.35rem;
}
.configuration-choices,
.configuration-cycles {
  display: flex;
  gap: 0.6rem;
  flex-wrap: wrap;
}
.configuration-choice {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  border: 1px solid var(--border);
  border-radius: var(--radius-control);
  padding: 0.75rem 1rem;
  cursor: pointer;
  font-size: 0.85rem;
}
.configuration-choice.selected {
  border-color: var(--brand);
  background: var(--brand-soft);
  color: var(--brand);
}
.configuration-choice input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}
.configuration-choice:focus-within {
  outline: 2px solid var(--brand);
  outline-offset: 3px;
}
.configuration-cycles .configuration-choice {
  min-width: 7rem;
  flex-direction: column;
}
.configuration-range {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  flex-wrap: wrap;
}
.configuration-range .ui-input {
  width: 6rem;
}
.configuration-range input[type="range"] {
  flex: 1;
  min-width: 8rem;
  accent-color: var(--brand);
}
.configuration-toggle {
  display: flex;
  gap: 0.5rem;
  align-items: center;
}
.configuration-summary {
  padding: 1.5rem;
  position: sticky;
  top: 6rem;
}
.configuration-summary dl {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.7rem;
  font-size: 0.8rem;
}
.configuration-summary dt {
  color: var(--text-secondary);
}
.configuration-summary dd {
  margin: 0;
  text-align: end;
  overflow-wrap: anywhere;
}
.configuration-quantity {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 0.85rem;
  padding: 1rem 0;
}
.configuration-quantity .ui-input {
  width: 5rem;
}
.configuration-price {
  border-top: 1px solid var(--border);
  padding: 1.5rem 0;
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}
.configuration-price span,
.configuration-price small,
.commerce-muted {
  color: var(--text-secondary);
  font-size: 0.8rem;
}
.configuration-price strong {
  font-size: 1.6rem;
  color: var(--brand);
}
.configuration-summary > .ui-button {
  width: 100%;
  justify-content: center;
}
.commerce-error {
  color: var(--danger);
}
@media (max-width: 1000px) {
  .configuration-layout {
    grid-template-columns: 1fr;
  }
  .configuration-summary {
    position: static;
  }
}
@media (max-width: 600px) {
  .configuration-field {
    grid-template-columns: 1fr;
    gap: 0.5rem;
  }
  .configuration-card {
    padding: 1.2rem;
  }
  .configuration-choice {
    padding: 0.6rem 0.8rem;
  }
}
</style>
