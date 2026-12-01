<script setup lang="ts">
import { computed, ref, watch } from "vue";
import {
  Cloud,
  Copy,
  Folder,
  KeyRound,
  Monitor,
  Pencil,
  Power,
  Server,
  ShieldCheck,
} from "@lucide/vue";
import { useAuthStore } from "@/stores/auth";
import { enumLabel } from "@/utils/format";
import {
  powerLabels,
  type ServiceDetail,
} from "@/modules/services/presentation";
import StatusBadge from "@/components/StatusBadge.vue";

const props = defineProps<{
  detail: ServiceDetail;
  power?: string;
  powerLoading?: boolean;
}>();
defineEmits<{ editRemark: []; connection: []; categories: [] }>();
const auth = useAuthStore();
const copyFeedback = ref("");
const host = computed(() => props.detail.host);
const kind = computed(() => props.detail.presentation.kind);
const infrastructure = computed(() =>
  ["dedicated", "cloud", "dcimcloud", "dcim", "bms"].includes(kind.value),
);
const icon = computed(() => {
  if (["cloud", "dcimcloud"].includes(kind.value)) return Cloud;
  if (["dedicated", "dcim", "bms"].includes(kind.value)) return Server;
  if (kind.value === "ssl") return ShieldCheck;
  if (kind.value === "software") return KeyRound;
  return Monitor;
});
const operatingSystem = computed(() => {
  if (host.value.os) return host.value.os;
  const configured = host.value.config_option.find((option) =>
    /操作系统|系统|operating.?system/i.test(option.key),
  );
  return typeof configured?.value === "string" ? configured.value : "—";
});
const cycle = computed(() =>
  enumLabel(auth.bootstrap?.labels?.billing_cycle, host.value.billingcycle),
);
const hasConnection = computed(
  () =>
    !["ssl", "software"].includes(kind.value) &&
    Boolean(
      host.value.username || host.value.password || host.value.dedicatedip,
    ),
);
const powerLabel = computed(() =>
  props.powerLoading ? "读取中…" : (powerLabels[props.power ?? ""] ?? "未知"),
);
watch(
  () => host.value.id,
  () => {
    copyFeedback.value = "";
  },
);
async function copyIp() {
  const id = host.value.id;
  try {
    await navigator.clipboard.writeText(host.value.dedicatedip);
    if (id === host.value.id) copyFeedback.value = "IP 已复制";
  } catch {
    if (id === host.value.id) copyFeedback.value = "请手动选择并复制 IP";
  }
}
</script>

<template>
  <section
    class="ui-card service-summary"
    :class="{ 'service-summary--infrastructure': infrastructure }"
    :data-service-kind="kind"
  >
    <div class="service-summary__identity">
      <div class="service-summary__icon" aria-hidden="true">
        <component :is="icon" :size="30" />
      </div>
      <div class="service-summary__identity-text">
        <div class="service-summary__title">
          <h2>
            {{
              host.product_name ||
              host.productname ||
              host.name ||
              detail.presentation.label
            }}
          </h2>
          <StatusBadge :status="host.domainstatus" />
        </div>
        <p class="service-summary__identifier">
          {{ host.domain || `#${host.id}` }}
        </p>
        <p class="service-summary__remark">
          <span>{{ host.remark || "暂无备注" }}</span>
          <button
            v-if="auth.can('manageproducts')"
            class="ui-icon-button"
            type="button"
            aria-label="修改备注"
            @click="$emit('editRemark')"
          >
            <Pencil :size="14" />
          </button>
        </p>
      </div>
    </div>
    <dl v-if="infrastructure" class="service-summary__facts">
      <div>
        <dt>操作系统</dt>
        <dd>{{ operatingSystem }}</dd>
      </div>
      <div>
        <dt>IP 地址</dt>
        <dd>
          {{ host.dedicatedip || "—"
          }}<button
            v-if="host.dedicatedip"
            type="button"
            class="ui-icon-button"
            aria-label="复制 IP"
            @click="copyIp"
          >
            <Copy :size="14" />
          </button>
        </dd>
      </div>
      <div>
        <dt>计费周期</dt>
        <dd>{{ cycle || "—" }}</dd>
      </div>
    </dl>
    <div v-else class="service-summary__product-type">
      <span>{{ detail.presentation.label }}</span>
      <p>
        {{
          kind === "ssl"
            ? "证书签发 · 域名验证 · 证书下载"
            : kind === "software"
              ? "软件授权 · 授权信息 · 相关下载"
              : "订购信息与当前产品开放的服务功能"
        }}
      </p>
    </div>
    <div class="service-summary__footer">
      <div class="service-summary__state">
        <span
          v-if="infrastructure && (power || powerLoading)"
          class="service-summary__power"
          :aria-busy="powerLoading"
        >
          <span
            v-if="powerLoading"
            class="ui-spinner"
            aria-hidden="true"
          /><Power v-else :size="15" aria-hidden="true" /> 电源：{{
            powerLabel
          }}
        </span>
        <span v-if="copyFeedback" role="status">{{ copyFeedback }}</span>
        <span v-if="host.suspend_reason" class="service-summary__suspended"
          >暂停原因：{{ host.suspend_reason }}</span
        >
      </div>
      <div class="ui-actions service-summary__actions">
        <button
          v-if="hasConnection"
          class="ui-button service-summary__button"
          type="button"
          @click="$emit('connection')"
        >
          <KeyRound :size="14" /> 登录信息
        </button>
        <button
          v-if="auth.can('manageproducts')"
          class="ui-button service-summary__button"
          type="button"
          @click="$emit('categories')"
        >
          <Folder :size="14" /> 分类
        </button>
        <RouterLink
          v-if="
            detail.presentation.actions.transfer && auth.can('manageproducts')
          "
          class="ui-button service-summary__button"
          :to="{ path: '/transfers', query: { host_id: host.id } }"
          >转移产品</RouterLink
        >
      </div>
    </div>
  </section>
</template>

<style scoped>
.service-summary {
  display: grid;
  grid-template-columns: minmax(0, 1.3fr) minmax(0, 2fr);
  gap: var(--space-6);
  margin-bottom: var(--space-6);
}
.service-summary--infrastructure {
  color: var(--color-on-brand);
  background: var(--brand-gradient);
  border-color: transparent;
}
.service-summary__identity {
  display: flex;
  align-items: center;
  gap: var(--space-4);
  min-width: 0;
}
.service-summary__icon {
  display: grid;
  place-items: center;
  flex: 0 0 58px;
  width: 58px;
  height: 58px;
  color: var(--color-brand);
  background: var(--color-brand-subtle);
  border-radius: var(--radius-panel);
}
.service-summary--infrastructure .service-summary__icon {
  color: var(--color-on-brand);
  background: color-mix(in srgb, var(--color-on-brand) 14%, transparent);
}
.service-summary__identity-text {
  min-width: 0;
}
.service-summary__title {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: var(--space-2);
}
.service-summary__title h2 {
  margin: 0;
  color: inherit;
  font-size: var(--font-size-section);
  overflow-wrap: anywhere;
}
.service-summary__identifier {
  margin: var(--space-2) 0;
  overflow-wrap: anywhere;
}
.service-summary__remark {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin: 0;
  font-size: var(--font-size-sm);
  opacity: 0.85;
  overflow-wrap: anywhere;
}
.service-summary__remark .ui-icon-button {
  color: inherit;
  flex-shrink: 0;
}
.service-summary__facts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--space-4);
  margin: 0;
  align-self: center;
}
.service-summary__facts > div {
  min-width: 0;
  padding-left: var(--space-5);
  border-left: 1px solid
    color-mix(in srgb, var(--color-on-brand) 25%, transparent);
}
.service-summary__facts dt {
  opacity: 0.7;
  font-size: var(--font-size-sm);
  margin-bottom: var(--space-3);
}
.service-summary__facts dd {
  margin: 0;
  font-weight: var(--font-weight-medium);
  overflow-wrap: anywhere;
}
.service-summary__facts .ui-icon-button {
  color: inherit;
  vertical-align: middle;
}
.service-summary__product-type {
  align-self: center;
  color: var(--color-text-secondary);
}
.service-summary__product-type > span {
  color: var(--color-brand);
  font-weight: var(--font-weight-medium);
}
.service-summary__product-type p {
  margin-bottom: 0;
}
.service-summary__footer {
  grid-column: 1 / -1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--space-4);
  flex-wrap: wrap;
  padding-top: var(--space-4);
  border-top: 1px solid var(--color-border);
}
.service-summary--infrastructure .service-summary__footer {
  border-color: color-mix(in srgb, var(--color-on-brand) 20%, transparent);
}
.service-summary__state {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  flex-wrap: wrap;
}
.service-summary__power {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
}
.service-summary__power .ui-spinner {
  width: 14px;
  height: 14px;
  border-color: currentColor;
  border-right-color: transparent;
}
.service-summary__suspended {
  overflow-wrap: anywhere;
}
.service-summary__actions {
  margin-left: auto;
}
.service-summary--infrastructure .service-summary__button {
  color: var(--color-on-brand);
  background: color-mix(in srgb, var(--color-on-brand) 12%, transparent);
  border-color: color-mix(in srgb, var(--color-on-brand) 30%, transparent);
}
.service-summary--infrastructure .service-summary__button:hover {
  background: color-mix(in srgb, var(--color-on-brand) 20%, transparent);
}
@media (max-width: 1000px) {
  .service-summary {
    grid-template-columns: 1fr;
  }
  .service-summary__facts > div {
    padding-left: 0;
    border-left: 0;
  }
}
@media (max-width: 480px) {
  .service-summary__facts {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .service-summary__actions {
    margin-left: 0;
  }
}
</style>
