<script setup lang="ts">
import { computed, ref } from "vue";
import { RouterLink } from "vue-router";
import {
  ArrowUpRight,
  BadgeCheck,
  ChevronRight,
  Grid2X2,
  Mail,
  Phone,
  ShieldCheck,
} from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useFitText } from "@/composables/useFitText";
import { useAuthStore } from "@/stores/auth";
import PageState from "@/components/PageState.vue";
import StatusBadge from "@/components/StatusBadge.vue";
import { money, date, safeUrl } from "@/utils/format";
interface Resource {
  id: number;
  product_name: string;
  domain: string;
  domainstatus: string;
  dedicatedip: string;
  nextduedate: number;
  amount: string;
  billingcycle: string;
}
interface Dashboard {
  account?: {
    id: number;
    username: string;
    created_at: number | string;
    masked_account: string;
    group_name: string;
    avatar: string;
  };
  security?: {
    verified?: boolean;
    email_bound?: boolean;
    phone_bound?: boolean;
    password_set?: boolean;
  } | null;
  groups?: { id: number; name: string; count: number }[] | null;
  resources?: Resource[] | null;
  activity?: {
    created7: number;
    created30: number;
    payments30: string | null;
  } | null;
  finance?: { monthly_total: string | null } | null;
  hosts: { status: string; total: number }[] | null;
  tickets: number | null;
  unpaid: { total: number; amount: string; month_amount?: string } | null;
  balance: string | null;
  currency?: { prefix?: string; suffix?: string } | null;
}
const auth = useAuthStore();
// The dashboard amount is the only value that can outgrow its column.
const activityAmount = ref<HTMLElement | null>(null);
useFitText(activityAmount, { max: 26, min: 16 });
const { data, loading, error, reload } = useResource<Dashboard>(
  ref("/dashboard"),
);
const news = useResource<{
  list: { id: number; title: string; push_time: number }[];
}>(ref("/public/news"), ref({ page: 1, limit: 5, search: "" }));
const accountName = computed(
  () => data.value?.account?.username || auth.user?.username || "",
);
const avatar = computed(() => safeUrl(data.value?.account?.avatar));
const currency = computed(
  () => data.value?.currency ?? auth.bootstrap?.currency,
);
function amount(value: unknown, withCurrency = true): string {
  return value === null ||
    value === undefined ||
    value === "" ||
    !Number.isFinite(Number(value))
    ? "—"
    : withCurrency
      ? `${currency.value?.prefix || ""}${money(value)}${currency.value?.suffix || ""}`
      : money(value);
}
function count(value: unknown): string {
  return typeof value === "number" && Number.isFinite(value)
    ? String(value)
    : "—";
}
const funds = computed(() =>
  [
    {
      title: "当前余额",
      value: amount(data.value?.balance),
      amount: true,
      path: "/balance/add",
      permission: "invoices",
    },
    {
      title: "待处理工单",
      value: count(data.value?.tickets),
      path: "/tickets",
      permission: "tickets",
    },
    {
      title: "未支付账单",
      value: count(data.value?.unpaid?.total),
      path: "/billing?status=Unpaid",
      permission: "invoices",
    },
    {
      title: "产品数量",
      value: data.value?.hosts
        ? count(data.value.hosts.reduce((sum, item) => sum + item.total, 0))
        : "—",
      path: "/services",
      permission: "products",
    },
  ].filter((item) => auth.can(item.permission)),
);
const checks = computed(() => [
  {
    title: "实名认证",
    value: data.value?.security?.verified,
    yes: "已实名认证",
    no: "未实名认证",
    path: "/verification",
    icon: BadgeCheck,
  },
  {
    title: "安全密码",
    value: data.value?.security?.password_set,
    yes: "已设置密码",
    no: "未设置密码",
    path: "/security",
    icon: ShieldCheck,
  },
  {
    title: "手机号码",
    value: data.value?.security?.phone_bound,
    yes: "已绑定手机",
    no: "未绑定手机",
    path: "/security",
    icon: Phone,
  },
  {
    title: "电子邮箱",
    value: data.value?.security?.email_bound,
    yes: "已绑定邮箱",
    no: "未绑定邮箱",
    path: "/security",
    icon: Mail,
  },
]);
const resourceSort = ref<"asc" | "desc">("asc");
const limit = ref(6);
const visibleResources = computed(() =>
  [...(data.value?.resources ?? [])]
    .sort((a, b) => {
      const difference =
        Number(a.nextduedate) - Number(b.nextduedate) || a.id - b.id;
      return resourceSort.value === "asc" ? difference : -difference;
    })
    .slice(0, limit.value),
);
const cycles: Record<string, string> = {
  monthly: "月付",
  quarterly: "季付",
  semiannually: "半年付",
  annually: "年付",
  biennially: "两年付",
  triennially: "三年付",
  onetime: "一次性",
  free: "免费",
  ontrial: "试用",
  hour: "小时",
  day: "天",
};
function dueDate(resource: Resource): string {
  return ["free", "onetime"].includes(resource.billingcycle)
    ? "—"
    : date(resource.nextduedate);
}
const balanceRatio = computed(() => {
  const balance = data.value?.balance,
    unpaid = data.value?.unpaid?.month_amount ?? data.value?.unpaid?.amount;
  if (
    !auth.can("invoices") ||
    balance === null ||
    balance === undefined ||
    unpaid === null ||
    unpaid === undefined ||
    balance === "" ||
    unpaid === "" ||
    !Number.isFinite(Number(balance)) ||
    !Number.isFinite(Number(unpaid))
  )
    return null;
  const credit = Math.max(0, Number(balance)),
    debt = Math.max(0, Number(unpaid));
  return credit + debt > 0 ? credit / (credit + debt) : 0;
});
const circumference = 2 * Math.PI * 64;
const terms = computed(() => safeUrl(auth.bootstrap?.site.terms_url));
</script>
<template>
  <div class="dashboard" data-page="clientarea" data-reference-theme="QRuser">
    <PageState :loading="loading" :error="error" @retry="reload">
      <section
        class="ui-card dashboard-account"
        data-dashboard-region="account"
        aria-label="账户概览"
      >
        <div class="dashboard-identity">
          <span class="dashboard-avatar" aria-hidden="true"
            ><img v-if="avatar" :src="avatar" alt="" /><span v-else>{{
              accountName.slice(0, 1).toUpperCase()
            }}</span></span
          >
          <div class="dashboard-account-details">
            <strong class="dashboard-welcome">欢迎您回来</strong>
            <div class="dashboard-name">
              <RouterLink v-if="auth.can('profile')" to="/profile">{{
                accountName
              }}</RouterLink
              ><span v-else>{{ accountName }}</span
              ><span v-if="data?.account?.group_name" class="dashboard-group">{{
                data.account.group_name
              }}</span>
            </div>
            <div class="dashboard-account-meta">
              <span v-if="data?.account?.masked_account"
                >登录账号：{{ data.account.masked_account }}</span
              ><span v-if="data?.account?.id"
                >账户 ID：{{ data.account.id }}</span
              >
            </div>
          </div>
        </div>
        <div v-if="funds.length" class="dashboard-funds">
          <RouterLink
            v-for="item in funds"
            :key="item.title"
            :to="item.path"
            class="dashboard-fund"
            :class="{ 'is-amount': item.amount }"
            ><span>{{ item.title }}</span
            ><strong>{{ item.value }}</strong></RouterLink
          >
        </div>
      </section>
      <p v-if="data?.account?.created_at" class="dashboard-mobile-created">
        开户时间：{{ date(data.account.created_at)
        }}<RouterLink to="/logs?type=login">登录记录</RouterLink>
      </p>
      <div class="dashboard-columns">
        <div class="dashboard-main">
          <section
            v-if="auth.can('profile')"
            class="ui-card"
            data-dashboard-region="security"
          >
            <h2>安全中心</h2>
            <div v-if="data?.security" class="dashboard-security">
              <RouterLink
                v-for="item in checks"
                :key="item.title"
                :to="item.path"
                :class="[
                  'dashboard-security-item',
                  { 'is-complete': item.value === true },
                ]"
                ><component
                  :is="item.icon"
                  :size="18"
                  aria-hidden="true" /><span>{{
                  item.value === true
                    ? item.yes
                    : item.value === false
                      ? item.no
                      : `${item.title}状态未提供`
                }}</span
                ><ArrowUpRight :size="13" aria-hidden="true"
              /></RouterLink>
            </div>
            <p v-else class="dashboard-missing">安全状态暂未提供</p>
          </section>
          <section
            v-if="auth.can('products')"
            class="ui-card"
            data-dashboard-region="groups"
          >
            <h2>已开通产品</h2>
            <div v-if="data?.groups?.length" class="dashboard-groups">
              <RouterLink
                v-for="group in data.groups"
                :key="group.id"
                :to="{ path: '/services', query: { cate_id: group.id } }"
                ><span
                  ><Grid2X2 :size="17" aria-hidden="true" />{{
                    group.name
                  }}</span
                ><span>({{ group.count }})</span></RouterLink
              >
            </div>
            <p v-else class="dashboard-missing">
              {{ data?.groups ? "暂无已开通产品" : "产品分组暂未提供" }}
            </p>
          </section>
          <section
            v-if="auth.can('products')"
            class="ui-card dashboard-resources"
            data-dashboard-region="resources"
          >
            <div class="dashboard-section-title">
              <h2>资源列表</h2>
              <RouterLink to="/services">查看全部实例</RouterLink>
            </div>
            <div v-if="data?.resources" class="ui-table-wrap">
              <table class="ui-table">
                <colgroup>
                  <col class="resource-status" />
                  <col class="resource-name" />
                  <col class="resource-date" />
                  <col class="resource-price" />
                  <col class="resource-ip" />
                </colgroup>
                <thead>
                  <tr>
                    <th>机器状态</th>
                    <th>主机名</th>
                    <th>
                      <button
                        class="dashboard-sort"
                        :aria-label="
                          resourceSort === 'asc'
                            ? '按到期时间降序'
                            : '按到期时间升序'
                        "
                        @click="
                          resourceSort = resourceSort === 'asc' ? 'desc' : 'asc'
                        "
                      >
                        到期时间<span aria-hidden="true">{{
                          resourceSort === "asc" ? "↑" : "↓"
                        }}</span>
                      </button>
                    </th>
                    <th>费用</th>
                    <th>IP</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="resource in visibleResources"
                    :key="resource.id"
                    :data-resource-id="resource.id"
                  >
                    <td><StatusBadge :status="resource.domainstatus" /></td>
                    <td>
                      <RouterLink :to="`/services/${resource.id}`"
                        >{{ resource.product_name
                        }}<template v-if="resource.domain"
                          >({{ resource.domain }})</template
                        ></RouterLink
                      >
                    </td>
                    <td>{{ dueDate(resource) }}</td>
                    <td>
                      {{
                        resource.billingcycle === "free"
                          ? "免费"
                          : `${amount(resource.amount)} / ${cycles[resource.billingcycle] || resource.billingcycle}`
                      }}
                    </td>
                    <td>{{ resource.dedicatedip || "—" }}</td>
                  </tr>
                  <tr v-if="!visibleResources.length">
                    <td colspan="5" class="dashboard-empty">
                      暂无资源 <RouterLink to="/catalog">创建实例</RouterLink>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-else class="dashboard-missing">资源数据暂未提供</p>
            <label
              v-if="data?.resources && data.resources.length > 6"
              class="dashboard-resource-limit"
              >显示<select
                v-model.number="limit"
                class="ui-select dashboard-resource-select"
                aria-label="资源显示数量"
              >
                <option :value="6">6 条</option>
                <option :value="10">10 条</option>
              </select></label
            >
          </section>
          <div
            class="dashboard-recommendations"
            data-dashboard-region="recommendations"
          >
            <section
              v-if="auth.can('affiliates')"
              class="ui-card dashboard-affiliate"
            >
              <h2>推广返利</h2>
              <div
                class="dashboard-affiliate-copy"
                :style="{
                  backgroundImage:
                    'url(/themes/clientarea/QRuser/assets/static/images/cm.svg)',
                }"
              >
                <h3>邀请好友，共享好服务</h3>
                <p>
                  成为{{
                    auth.bootstrap?.site.name
                  }}的推广伙伴，邀请用户使用服务。
                </p>
                <RouterLink to="/affiliates"
                  >进入推广联盟 <ArrowUpRight :size="13" aria-hidden="true"
                /></RouterLink>
              </div>
            </section>
            <section class="ui-card">
              <h2>推荐服务</h2>
              <div class="dashboard-shortcuts">
                <RouterLink to="/news"
                  >新闻公告<ArrowUpRight :size="13" /></RouterLink
                ><RouterLink to="/knowledgebase"
                  >帮助中心<ArrowUpRight :size="13" /></RouterLink
                ><a
                  v-if="terms"
                  :href="terms"
                  target="_blank"
                  rel="noopener noreferrer"
                  >服务条款<ArrowUpRight :size="13" /></a
                ><RouterLink to="/downloads"
                  >文件下载<ArrowUpRight :size="13" /></RouterLink
                ><RouterLink v-if="auth.can('affiliates')" to="/affiliates"
                  >推广联盟<ArrowUpRight :size="13" /></RouterLink
                ><RouterLink
                  v-if="
                    auth.can('profile') && auth.bootstrap?.auth.contact_id === 0
                  "
                  to="/api"
                  >API 管理<ArrowUpRight :size="13"
                /></RouterLink>
              </div>
            </section>
          </div>
        </div>
        <aside class="dashboard-side">
          <section
            v-if="auth.can('products')"
            class="ui-card"
            data-dashboard-region="activity"
          >
            <h2>待办事项</h2>
            <div v-if="data?.activity" class="dashboard-activity">
              <RouterLink to="/services"
                ><strong>{{ count(data.activity.created7) }}</strong
                ><span>7天内新增业务</span></RouterLink
              ><RouterLink to="/services"
                ><strong>{{ count(data.activity.created30) }}</strong
                ><span>30天内新增业务</span></RouterLink
              >
              <div
                v-if="auth.can('invoices')"
                class="dashboard-activity-amount"
              >
                <strong
                  ref="activityAmount"
                  :aria-label="amount(data.activity.payments30)"
                  >{{ amount(data.activity.payments30, false) }}</strong
                ><span>30天内入账金额</span>
              </div>
            </div>
            <p v-else class="dashboard-missing">近期业务数据暂未提供</p>
          </section>
          <section
            v-if="auth.can('invoices')"
            class="ui-card"
            data-dashboard-region="finance"
          >
            <h2>账务信息</h2>
            <div class="dashboard-finance">
              <div class="dashboard-balance-chart">
                <svg
                  viewBox="0 0 180 180"
                  role="img"
                  :aria-label="
                    balanceRatio === null
                      ? '余额比例暂未提供'
                      : `当前余额占余额与待支付账单总额 ${Math.round(balanceRatio * 100)}%`
                  "
                  :data-balance-ratio="balanceRatio ?? ''"
                >
                  <circle class="balance-track" cx="90" cy="90" r="64" />
                  <circle
                    v-if="balanceRatio !== null"
                    class="balance-value"
                    cx="90"
                    cy="90"
                    r="64"
                    :stroke-dasharray="`${circumference * balanceRatio} ${circumference}`"
                    transform="rotate(90 90 90)"
                  />
                  <text
                    class="balance-number"
                    x="90"
                    y="87"
                    text-anchor="middle"
                  >
                    {{ amount(data?.balance) }}
                  </text>
                  <text
                    class="balance-caption"
                    x="90"
                    y="109"
                    text-anchor="middle"
                  >
                    当前余额
                  </text>
                </svg>
              </div>
              <div class="dashboard-finance-details">
                <span>入账记录</span>
                <p>本月入账：{{ amount(data?.finance?.monthly_total) }}</p>
                <span>账单记录</span
                ><RouterLink to="/billing?status=Unpaid"
                  >未支付：{{
                    amount(data?.unpaid?.month_amount ?? data?.unpaid?.amount)
                  }}</RouterLink
                ><RouterLink
                  v-if="auth.bootstrap?.features.recharge"
                  to="/balance/add"
                  class="ui-button ui-button-primary"
                  >充值</RouterLink
                >
              </div>
            </div>
          </section>
          <section class="ui-card" data-dashboard-region="news">
            <div class="dashboard-section-title">
              <h2>公告</h2>
              <RouterLink to="/news">查看更多</RouterLink>
            </div>
            <PageState
              :loading="news.loading.value"
              :error="news.error.value"
              :empty="!news.data.value?.list.length"
              empty-text="暂无公告"
              @retry="news.reload"
              ><ol class="dashboard-timeline">
                <li v-for="item in news.data.value?.list" :key="item.id">
                  <time
                    >{{ date(item.push_time) }}
                    <ChevronRight :size="14" aria-hidden="true" /></time
                  ><RouterLink :to="`/news/${item.id}`">{{
                    item.title
                  }}</RouterLink>
                </li>
              </ol></PageState
            >
          </section>
        </aside>
      </div>
    </PageState>
  </div>
</template>
<style scoped>
.dashboard {
  display: grid;
  gap: var(--section-gap);
  min-width: 0;
}
.dashboard h2 {
  font-size: 15px;
  font-weight: var(--font-weight-bold);
  margin: 0 0 24px;
  border-left: 3px solid var(--color-brand);
  padding-left: 14px;
}
.dashboard h3 {
  font-size: 14px;
  font-weight: var(--font-weight-bold);
}
.dashboard-account {
  display: flex;
  align-items: center;
  padding: 24px;
}
.dashboard-identity {
  display: flex;
  align-items: center;
  width: 30%;
  min-width: 0;
  gap: 16px;
}
.dashboard-avatar {
  display: grid;
  place-items: center;
  width: 80px;
  height: 80px;
  flex-shrink: 0;
  border-radius: 50%;
  color: var(--color-on-brand);
  background: var(--color-brand);
  border: 8px solid var(--color-glass-border);
  font-size: 30px;
  overflow: hidden;
}
.dashboard-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.dashboard-account-details {
  min-width: 0;
  flex: 1;
}
.dashboard-welcome {
  font-size: 13px;
  display: block;
}
.dashboard-name {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 5px;
  margin: 3px 0 5px;
}
.dashboard-name > a,
.dashboard-name > span:first-child {
  font-size: 22px;
  color: var(--color-text-strong);
  overflow-wrap: anywhere;
}
.dashboard-name .dashboard-group {
  font-size: 12px;
  border: 3px solid var(--color-glass-border);
  border-radius: var(--radius-pill);
  background: var(--color-neutral);
  color: var(--color-on-brand);
  padding: 1px 5px;
  white-space: nowrap;
}
.dashboard-account-meta {
  font-size: 12px;
  display: flex;
  flex-wrap: wrap;
  column-gap: 12px;
  color: var(--color-text-secondary);
}
.dashboard-funds {
  width: 70%;
  display: flex;
  align-items: center;
}
.dashboard-fund {
  flex: 1;
  min-width: 0;
  color: var(--color-text-strong);
  padding: 0 20px;
  border-left: 1px solid var(--color-border);
  /* Keep ordinary amounts at the legacy size and wrap long values inside
     their own column rather than reducing financial text below 16px. */
  container-type: inline-size;
}
/* The balance is the longest value; give it extra room instead of shrinking
   every figure down to the narrowest column. */
.dashboard-fund.is-amount {
  flex-grow: 1.6;
}
.dashboard-fund.is-amount > strong {
  font-size: clamp(16px, 13cqw, 28px);
  min-width: 0;
  white-space: normal;
  overflow-wrap: anywhere;
}
.dashboard-fund > span {
  display: block;
  font-size: 12px;
  color: var(--color-text-secondary);
}
.dashboard-fund > strong {
  display: block;
  font-size: 28px;
  font-weight: var(--font-weight-normal);
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
  letter-spacing: -0.2px;
}
.dashboard-mobile-created {
  display: none;
}
.dashboard-columns {
  display: grid;
  grid-template-columns: minmax(0, 8fr) minmax(0, 4fr);
  gap: var(--section-gap);
  align-items: start;
}
.dashboard-main,
.dashboard-side {
  display: grid;
  gap: var(--section-gap);
  min-width: 0;
}
.dashboard-side {
  container: dashboard-side / inline-size;
}
.dashboard-security {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
}
.dashboard-security-item {
  display: flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 12px;
  border-radius: var(--radius-control);
  background: var(--color-surface-subtle);
  color: var(--color-text-secondary);
  font-size: 12px;
  min-width: 0;
}
.dashboard-security-item > span {
  min-width: 0;
  white-space: nowrap;
  text-overflow: ellipsis;
  overflow: hidden;
}
.dashboard-security-item > svg {
  flex-shrink: 0;
}
.dashboard-groups {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px 20px;
  margin-bottom: 8px;
}
.dashboard-groups a {
  min-height: 52px;
  padding: 0 20px;
  border: 2px solid var(--color-edge-highlight);
  border-radius: var(--radius-control);
  background: var(--surface-gradient);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  color: var(--color-brand);
}
.dashboard-groups a > span:first-child {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  overflow-wrap: anywhere;
}
.dashboard-groups a:hover {
  background: var(--color-surface-hover);
  border-color: var(--color-brand);
}
.dashboard-section-title {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 24px;
}
.dashboard-section-title h2 {
  margin-bottom: 0;
}
.dashboard-section-title > a {
  font-size: 12px;
  white-space: nowrap;
}
.dashboard-resources .ui-table-wrap {
  border-radius: 0;
}
.dashboard-resources .ui-table {
  font-size: 12px;
}
.dashboard-resources .ui-table td,
.dashboard-resources .ui-table th {
  padding: 12px;
}
.resource-status,
.resource-name,
.resource-date {
  width: 25%;
}
.resource-price {
  width: 15%;
}
.resource-ip {
  width: 10%;
}
.dashboard-sort {
  border: 0;
  background: transparent;
  padding: 0;
  color: inherit;
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.dashboard-resource-limit {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 6px;
  font-size: 12px;
  margin-top: 12px;
}
.dashboard-resource-limit select {
  border: 1px solid var(--color-border);
  background: var(--color-surface);
  color: var(--color-text);
  padding: 3px;
}
.dashboard-empty {
  text-align: center;
  height: 150px;
}
.dashboard-missing {
  min-height: 52px;
  display: flex;
  align-items: center;
  color: var(--color-text-secondary);
}
.dashboard-recommendations {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--section-gap);
}
.dashboard-recommendations > section:only-child {
  grid-column: 1 / -1;
}
.dashboard-affiliate-copy {
  padding-top: 6px;
  min-height: 146px;
  background-position: right bottom;
  background-repeat: no-repeat;
  background-size: 90px;
}
.dashboard-affiliate-copy p {
  margin: 12px 0;
  color: var(--color-text-secondary);
  line-height: 1.8;
}
.dashboard-affiliate-copy a {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.dashboard-shortcuts {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px 16px;
}
.dashboard-shortcuts a {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 5px;
  color: var(--color-text);
}
.dashboard-activity {
  display: grid;
  /* The monetary column needs room for a full amount at 26px (a 130.2px
     string plus the 2px border and rounding room); the two counts only hold short integers, so
     they take whatever is left. */
  grid-template-columns:
    minmax(0, 1fr)
    minmax(0, 1fr)
    minmax(134px, 1.4fr);
  gap: 20px;
  align-items: center;
  min-height: 100px;
  margin: 8px 0;
}
.dashboard-activity > a,
.dashboard-activity-amount {
  border: 1px solid var(--color-border);
  padding: 10px 0;
  display: grid;
  text-align: center;
  gap: 4px;
  color: var(--color-text);
  font-size: 13px;
  min-width: 0;
  overflow-wrap: anywhere;
  container-type: inline-size;
}
.dashboard-activity strong {
  font-size: 26px;
  font-weight: var(--font-weight-normal);
  color: var(--color-warning);
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
  overflow-wrap: normal;
}
.dashboard-activity-amount {
  grid-column: auto;
}
/* useFitText sets the exact size for the rendered string. The fallback keeps
   the value readable and complete even before (or without) that measurement. */
.dashboard-activity-amount strong {
  font-size: 26px;
  min-width: 0;
  white-space: normal;
  overflow-wrap: anywhere;
  font-variant-numeric: tabular-nums;
}
@container dashboard-side (max-width: 340px) {
  .dashboard-activity {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .dashboard-activity-amount {
    grid-column: 1 / -1;
  }
}
.dashboard-finance {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  align-items: center;
}
.dashboard-balance-chart svg {
  width: 100%;
  max-width: 132px;
  display: block;
  margin: auto;
}
.balance-track,
.balance-value {
  fill: none;
  stroke-width: 9;
}
.balance-track {
  stroke: var(--color-neutral-subtle);
}
.balance-value {
  stroke: var(--color-brand);
}
.balance-number {
  font-size: 16px;
  fill: var(--color-brand);
}
.balance-caption {
  font-size: 12px;
  fill: var(--color-text-strong);
}
.dashboard-finance-details {
  min-width: 0;
  display: grid;
  gap: 6px;
  font-size: 12px;
}
.dashboard-finance-details > span {
  color: var(--color-text-secondary);
}
.dashboard-finance-details > span:not(:first-child) {
  margin-top: 8px;
}
.dashboard-finance-details > a:not(.ui-button) {
  color: var(--color-text);
}
.dashboard-finance-details .ui-button {
  justify-self: start;
  min-height: 30px;
  margin-top: 8px;
  padding: 4px 16px;
}
.dashboard-timeline {
  list-style: none;
  margin: 0 0 0 7px;
  padding: 0 0 0 24px;
  border-left: 2px dashed var(--color-border);
}
.dashboard-timeline li {
  position: relative;
  padding-bottom: 24px;
}
.dashboard-timeline li:last-child {
  padding-bottom: 0;
}
.dashboard-timeline li::before {
  content: "";
  position: absolute;
  left: -31px;
  top: 4px;
  width: 12px;
  height: 12px;
  background: var(--color-surface);
  border: 2px solid var(--color-brand);
  border-radius: 50%;
}
.dashboard-timeline time {
  display: flex;
  align-items: center;
  gap: 4px;
  margin-bottom: 7px;
  font-size: 12px;
  color: var(--color-text-strong);
}
.dashboard-timeline a {
  color: var(--color-text);
  overflow-wrap: anywhere;
}
@media (max-width: 1200px) {
  .dashboard-identity {
    width: 36%;
  }
  .dashboard-funds {
    width: 64%;
  }
  .dashboard-fund {
    padding: 0 12px;
  }
  .dashboard-avatar {
    width: 66px;
    height: 66px;
    font-size: 24px;
    border-width: 6px;
  }
  .dashboard-fund > strong {
    font-size: 24px;
  }
  .dashboard-fund.is-amount > strong {
    font-size: clamp(16px, 13cqw, 24px);
  }
  .dashboard-security {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    row-gap: 20px;
  }
}
@media (max-width: 800px) {
  .dashboard-account {
    flex-direction: column;
    align-items: stretch;
  }
  .dashboard-identity {
    width: 100%;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--color-border);
  }
  .dashboard-funds {
    width: 100%;
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .dashboard-fund {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-left: 0;
    border-bottom: 1px solid var(--color-border);
    padding: 16px 12px 16px 0;
    gap: 8px;
  }
  .dashboard-fund > strong {
    font-size: 18px;
  }
  .dashboard-fund.is-amount > strong {
    font-size: clamp(16px, 12cqw, 18px);
    text-align: right;
  }
  .dashboard-mobile-created {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 6px;
    font-size: 12px;
    color: var(--color-text-secondary);
  }
}
@media (max-width: 767px) {
  .dashboard-columns {
    grid-template-columns: 1fr;
  }
  .dashboard-recommendations {
    grid-template-columns: 1fr;
  }
  .dashboard-groups {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px 10px;
  }
  .dashboard-groups a {
    padding: 0 12px;
  }
  .dashboard-finance {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }
  .dashboard-name > a,
  .dashboard-name > span:first-child {
    font-size: 20px;
  }
}
</style>
