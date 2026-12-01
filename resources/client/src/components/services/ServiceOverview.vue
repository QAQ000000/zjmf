<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { ChevronDown, Copy } from "@lucide/vue";
import { request, errorMessage } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import { date, enumLabel, money } from "@/utils/format";
import type { ServiceDetail } from "@/modules/services/presentation";

const props = withDefaults(
  defineProps<{
    detail: ServiceDetail;
    main: { name: string; value: string }[];
    moduleLoading?: boolean;
    natAvailable?: boolean;
    usage?: boolean;
    busy?: boolean;
  }>(),
  { moduleLoading: false, natAvailable: false, usage: undefined, busy: false },
);
defineEmits<{ autoRenew: [] }>();
const auth = useAuthStore();
const host = computed(() => props.detail.host);
const expanded = ref(false);
const fields = computed(() => [
  ...host.value.config_option.map((field) => ({
    name: field.key,
    value: field.value,
  })),
  ...host.value.custom_field,
]);
const cycle = computed(() =>
  enumLabel(auth.bootstrap?.labels?.billing_cycle, host.value.billingcycle),
);
const recurring = computed(
  () => !["free", "onetime"].includes(host.value.billingcycle),
);
const automaticRenewal = computed(
  () => Number(host.value.initiative_renew) === 1,
);
const usageVisible = computed(
  () => props.usage ?? props.detail.presentation.usage,
);
const usage = computed(() => {
  const limit = Number(host.value.bwlimit),
    used = Number(host.value.bwusage);
  const quota = Number.isFinite(limit) && limit > 0 ? limit : 0;
  const consumed = Number.isFinite(used) ? Math.max(0, used) : 0;
  return {
    limit: quota,
    used: consumed,
    remaining: Math.max(0, quota - consumed),
    percent: quota ? Math.min(100, (consumed / quota) * 100) : 0,
  };
});
const nat = ref<{ nat_acl: string; nat_web: string } | null>(null);
const natLoading = ref(false),
  natError = ref(""),
  copied = ref("");
let natVersion = 0;
let natController: AbortController | undefined;
function text(value: unknown) {
  if (value === null || value === undefined || value === "") return "—";
  return typeof value === "object" ? JSON.stringify(value) : String(value);
}
function clearNat() {
  natVersion++;
  natController?.abort();
  nat.value = null;
  natError.value = copied.value = "";
  natLoading.value = false;
}
watch([() => host.value.id, () => props.natAvailable], clearNat, {
  flush: "sync",
});
watch(
  () => host.value.id,
  () => {
    expanded.value = false;
  },
  { flush: "sync" },
);
onBeforeUnmount(clearNat);
async function loadNat() {
  if (!props.natAvailable || natLoading.value) return;
  natController?.abort();
  natController = new AbortController();
  const signal = natController.signal,
    version = ++natVersion,
    id = host.value.id;
  natLoading.value = true;
  natError.value = "";
  try {
    const result = await request<{ nat_acl: string; nat_web: string }>(
      `/hosts/${id}/nat`,
      { signal },
    );
    if (version === natVersion && !signal.aborted) nat.value = result.data;
  } catch (failure) {
    if (version === natVersion && !signal.aborted)
      natError.value = errorMessage(failure);
  } finally {
    if (version === natVersion) natLoading.value = false;
  }
}
async function copy(value: string) {
  const version = natVersion;
  try {
    await navigator.clipboard.writeText(value);
    if (version === natVersion) copied.value = "已复制";
  } catch {
    if (version === natVersion) copied.value = "请手动选择并复制文本";
  }
}
</script>

<template>
  <div class="service-overview">
    <section
      v-if="main.length || detail.presentation.kind === 'software'"
      class="ui-card service-overview__main"
    >
      <h2>
        {{
          detail.presentation.kind === "software" ? "软件授权信息" : "产品信息"
        }}
      </h2>
      <div
        v-if="moduleLoading && !main.length"
        class="service-overview__loading"
        role="status"
      >
        <span class="ui-spinner" />正在读取授权信息…
      </div>
      <dl v-else-if="main.length" class="service-overview__description">
        <div v-for="(field, index) in main" :key="`${field.name}-${index}`">
          <dt>{{ field.name }}</dt>
          <dd>{{ field.value || "—" }}</dd>
        </div>
      </dl>
      <p v-else class="ui-muted">当前模块未提供授权信息。</p>
    </section>
    <section class="ui-card">
      <h2>订购信息</h2>
      <dl class="service-overview__description">
        <div>
          <dt>周期费用</dt>
          <dd class="service-overview__price">
            {{ auth.bootstrap?.currency?.prefix }}{{ money(host.amount)
            }}<span class="ui-muted"> / {{ cycle || "—" }}</span>
          </dd>
        </div>
        <div>
          <dt>订购时间</dt>
          <dd>{{ date(host.regdate) }}</dd>
        </div>
        <div>
          <dt>到期时间</dt>
          <dd>{{ recurring ? date(host.nextduedate) : "—" }}</dd>
        </div>
        <div
          v-if="
            detail.presentation.auto_renew_visible ??
            detail.presentation.actions.auto_renew
          "
        >
          <dt>余额自动续费</dt>
          <dd class="ui-actions">
            <span>{{ automaticRenewal ? "已开启" : "已关闭" }}</span
            ><button
              v-if="auth.can('manageproducts')"
              class="ui-button"
              type="button"
              :disabled="busy || !detail.presentation.actions.auto_renew"
              @click="$emit('autoRenew')"
            >
              {{
                busy
                  ? "保存中…"
                  : automaticRenewal
                    ? "关闭自动续费"
                    : "开启自动续费"
              }}
            </button>
            <small v-if="host.billingcycle === 'ontrial'" class="ui-muted"
              >试用期间暂不可更改自动续费</small
            >
          </dd>
        </div>
      </dl>
    </section>
    <section
      v-if="usageVisible"
      class="ui-card service-overview__usage"
      data-service-usage
    >
      <h2>本期流量用量</h2>
      <dl class="service-overview__usage-facts">
        <div>
          <dt>本期配额</dt>
          <dd>
            {{ usage.limit ? `${money(usage.limit)} GB` : "不限或未设置" }}
          </dd>
        </div>
        <div>
          <dt>已用流量</dt>
          <dd>{{ money(usage.used) }} GB</dd>
        </div>
        <div>
          <dt>剩余流量</dt>
          <dd>{{ usage.limit ? `${money(usage.remaining)} GB` : "—" }}</dd>
        </div>
      </dl>
      <div
        v-if="usage.limit"
        class="service-overview__usage-track"
        role="progressbar"
        aria-label="本期流量使用比例"
        :aria-valuenow="Number(usage.percent.toFixed(1))"
        :aria-valuemin="0"
        :aria-valuemax="100"
      >
        <span :style="{ width: `${usage.percent}%` }" />
      </div>
    </section>
    <section v-if="fields.length" class="ui-card" data-config-options>
      <h2>产品配置</h2>
      <dl class="service-overview__description service-overview__configuration">
        <div
          v-for="(field, index) in fields.slice(0, 4)"
          :key="`${field.name}-${index}`"
        >
          <dt>{{ field.name }}</dt>
          <dd>{{ text(field.value) }}</dd>
        </div>
      </dl>
      <div
        v-if="fields.length > 4"
        :id="`service-config-extra-${host.id}`"
        class="service-overview__more"
        :class="{ 'service-overview__more--expanded': expanded }"
        :aria-hidden="!expanded"
        :inert="!expanded || undefined"
      >
        <div class="service-overview__more-inner">
          <dl
            class="service-overview__description service-overview__configuration"
          >
            <div
              v-for="(field, index) in fields.slice(4)"
              :key="`${field.name}-${index}`"
            >
              <dt>{{ field.name }}</dt>
              <dd>{{ text(field.value) }}</dd>
            </div>
          </dl>
        </div>
      </div>
      <button
        v-if="fields.length > 4"
        class="ui-button ui-button--ghost service-overview__expand"
        type="button"
        :aria-expanded="expanded"
        :aria-controls="`service-config-extra-${host.id}`"
        @click="expanded = !expanded"
      >
        {{ expanded ? "收起更多信息" : "查看更多信息"
        }}<ChevronDown
          :size="16"
          :class="{ 'service-overview__chevron--expanded': expanded }"
        />
      </button>
    </section>
    <section v-if="natAvailable" class="ui-card service-overview__nat">
      <div class="ui-section-heading">
        <h2>NAT 连接信息</h2>
        <button
          class="ui-button"
          type="button"
          :disabled="natLoading"
          @click="loadNat"
        >
          {{ natLoading ? "读取中…" : nat ? "刷新连接信息" : "读取连接信息" }}
        </button>
      </div>
      <p v-if="natError" class="ui-error" role="alert">{{ natError }}</p>
      <div
        v-if="natLoading && !nat"
        class="service-overview__loading"
        role="status"
      >
        <span class="ui-spinner" />正在读取连接信息…
      </div>
      <dl v-else-if="nat" class="service-overview__description">
        <div>
          <dt>远程连接地址</dt>
          <dd>
            {{ nat.nat_acl || "未提供"
            }}<button
              v-if="nat.nat_acl"
              class="ui-icon-button"
              type="button"
              aria-label="复制远程连接地址"
              @click="copy(nat.nat_acl)"
            >
              <Copy :size="14" />
            </button>
          </dd>
        </div>
        <div>
          <dt>建站解析</dt>
          <dd>
            {{ nat.nat_web || "未提供"
            }}<button
              v-if="nat.nat_web"
              class="ui-icon-button"
              type="button"
              aria-label="复制建站解析"
              @click="copy(nat.nat_web)"
            >
              <Copy :size="14" />
            </button>
          </dd>
        </div>
      </dl>
      <p v-else class="ui-muted">读取当前产品提供的远程连接地址与建站解析。</p>
      <p v-if="copied" class="ui-muted" role="status">{{ copied }}</p>
    </section>
  </div>
</template>

<style scoped>
.service-overview {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--space-6);
}
.service-overview__main,
.service-overview__nat,
.service-overview__usage {
  grid-column: 1 / -1;
}
.service-overview h2 {
  margin-top: 0;
  margin-bottom: var(--space-5);
  font-size: var(--font-size-section);
}
.service-overview__description {
  margin: 0;
}
.service-overview__description > div {
  display: grid;
  grid-template-columns: minmax(90px, 0.8fr) minmax(0, 1.8fr);
  gap: var(--space-4);
  padding: var(--space-3) 0;
  align-items: center;
}
.service-overview__description dt {
  color: var(--color-text-secondary);
}
.service-overview__description dd {
  margin: 0;
  min-width: 0;
  overflow-wrap: anywhere;
  white-space: pre-line;
}
.service-overview__price {
  font-size: var(--font-size-section);
  font-weight: var(--font-weight-medium);
}
.service-overview__price .ui-muted {
  font-size: var(--font-size-sm);
  font-weight: var(--font-weight-normal);
}
.service-overview__more {
  display: grid;
  grid-template-rows: 0fr;
  transition: grid-template-rows var(--duration-normal) ease;
}
.service-overview__more--expanded {
  grid-template-rows: 1fr;
}
.service-overview__more-inner {
  min-height: 0;
  overflow: hidden;
}
.service-overview__expand {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin: var(--space-3) auto 0;
}
.service-overview__expand svg {
  transition: transform var(--duration-normal) ease;
}
.service-overview__chevron--expanded {
  transform: rotate(180deg);
}
.service-overview__loading {
  display: flex;
  gap: var(--space-3);
  align-items: center;
  min-height: 90px;
  color: var(--color-text-secondary);
}
.service-overview__loading .ui-spinner {
  width: 20px;
  height: 20px;
}
.service-overview__nat .ui-section-heading h2 {
  margin-bottom: 0;
}
.service-overview__nat .ui-icon-button {
  vertical-align: middle;
  margin-left: var(--space-2);
}
.service-overview__usage-facts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--space-4);
  margin: 0 0 var(--space-5);
}
.service-overview__usage-facts dt {
  color: var(--color-text-secondary);
}
.service-overview__usage-facts dd {
  margin: var(--space-3) 0 0;
  font-size: var(--font-size-section);
  overflow-wrap: anywhere;
}
.service-overview__usage-track {
  height: 8px;
  overflow: hidden;
  border-radius: var(--radius-pill);
  background: var(--color-brand-subtle);
}
.service-overview__usage-track > span {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: var(--color-brand);
  transition: width var(--duration-normal) ease;
}
@media (max-width: 800px) {
  .service-overview {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 480px) {
  .service-overview__usage-facts {
    grid-template-columns: 1fr;
  }
  .service-overview__description > div {
    grid-template-columns: minmax(80px, 0.7fr) minmax(0, 1.4fr);
    gap: var(--space-3);
  }
}
@media (prefers-reduced-motion: reduce) {
  .service-overview__more,
  .service-overview__expand svg,
  .service-overview__usage-track > span {
    transition: none;
  }
}
</style>
