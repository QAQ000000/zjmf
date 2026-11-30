<script setup lang="ts">
import { computed, ref } from "vue";
import { RouterLink } from "vue-router";
import {
  Server,
  ReceiptText,
  Tickets,
  Wallet,
  ArrowUpRight,
  ShoppingBag,
} from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import PageState from "@/components/PageState.vue";
import { money, date } from "@/utils/format";

interface Dashboard {
  hosts: { status: string; total: number }[] | null;
  tickets: number | null;
  unpaid: { total: number; amount: string } | null;
  balance: string | null;
}
const auth = useAuthStore();
const { data, loading, error, reload } = useResource<Dashboard>(
  ref("/dashboard"),
);
const news = useResource<{
  list: { id: number; title: string; push_time: number }[];
}>(ref("/public/news"), ref({ page: 1, limit: 5, search: "" }));
const cards = computed(() =>
  [
    {
      label: "产品 / 服务",
      value:
        data.value?.hosts?.reduce((total, row) => total + row.total, 0) ?? 0,
      icon: Server,
      to: "/services",
      permission: "products",
    },
    {
      label: "待支付账单",
      value: data.value?.unpaid?.total ?? 0,
      icon: ReceiptText,
      to: "/billing?status=Unpaid",
      permission: "invoices",
    },
    {
      label: "待处理工单",
      value: data.value?.tickets ?? 0,
      icon: Tickets,
      to: "/tickets",
      permission: "tickets",
    },
    {
      label: "账户余额",
      value: data.value?.balance ?? auth.user?.credit ?? "—",
      icon: Wallet,
      to: "/balance/add",
      permission: "invoices",
    },
  ].filter((item) => auth.can(item.permission)),
);
</script>
<template>
  <header class="ui-page-heading">
    <div>
      <h1 class="ui-page-title">用户中心</h1>
      <p>欢迎回来，{{ auth.user?.username }}。在这里管理您的产品与服务。</p>
    </div>
    <RouterLink to="/catalog" class="ui-button ui-button--primary"
      ><ShoppingBag :size="16" />选购产品</RouterLink
    >
  </header>
  <PageState :loading="loading" :error="error" @retry="reload">
    <section class="dashboard-stats">
      <RouterLink
        v-for="item in cards"
        :key="item.label"
        :to="item.to"
        class="ui-card dashboard-stat"
        ><span class="dashboard-stat__icon"
          ><component :is="item.icon" :size="24" /></span
        ><span
          ><span class="ui-muted">{{ item.label }}</span
          ><strong>{{ item.value }}</strong></span
        ><ArrowUpRight class="ui-muted" :size="16"
      /></RouterLink>
    </section>
    <section class="dashboard-grid">
      <div class="ui-card">
        <div class="ui-section-heading">
          <h2>我的资源</h2>
          <RouterLink to="/services" v-if="auth.can('products')"
            >查看全部</RouterLink
          >
        </div>
        <div v-if="data?.hosts?.length" class="dashboard-resources">
          <RouterLink
            v-for="item in data.hosts"
            :key="item.status"
            :to="{ path: '/services', query: { domainstatus: item.status } }"
            ><Server :size="22" /><span>{{ item.status }}</span
            ><strong>{{ item.total }}</strong></RouterLink
          >
        </div>
        <div v-else class="ui-state">
          <Server :size="32" />
          <p>还没有产品资源？选购适合您的产品。</p>
          <RouterLink to="/catalog" class="ui-button">立即选购</RouterLink>
        </div>
      </div>
      <div class="ui-card" v-if="auth.can('invoices')">
        <h2>账户账务</h2>
        <dl class="ui-description">
          <dt>账户余额</dt>
          <dd>{{ money(data?.balance) }}</dd>
          <dt>待支付账单总额</dt>
          <dd>{{ money(data?.unpaid?.amount) }}</dd>
        </dl>
        <RouterLink to="/billing" class="ui-button">管理账单</RouterLink
        ><RouterLink
          v-if="auth.bootstrap?.features.recharge"
          to="/balance/add"
          class="ui-button"
          >账户充值</RouterLink
        >
      </div>
    </section>
    <section class="ui-card">
      <div class="ui-section-heading">
        <h2>最新公告</h2>
        <RouterLink to="/news">全部公告</RouterLink>
      </div>
      <ul class="ui-link-list">
        <li v-for="item in news.data.value?.list ?? []" :key="item.id">
          <RouterLink :to="`/news/${item.id}`">{{ item.title }}</RouterLink>
          <time>{{ date(item.push_time) }}</time>
        </li>
      </ul>
      <p v-if="!news.data.value?.list?.length" class="ui-muted">暂无公告</p>
    </section>
  </PageState>
</template>
<style scoped>
.dashboard-stats {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: var(--space-6);
  margin-bottom: var(--space-6);
}
.dashboard-stat {
  display: flex;
  align-items: center;
  gap: var(--space-4);
  color: var(--color-text);
}
.dashboard-stat strong {
  display: block;
  font-size: var(--font-size-amount);
  margin-top: var(--space-2);
}
.dashboard-stat__icon {
  background: var(--color-brand-soft);
  color: var(--color-brand);
  padding: var(--space-4);
  border-radius: var(--radius-panel);
  flex-shrink: 0;
}
.dashboard-stat > span:nth-child(2) {
  flex: 1;
  min-width: 0;
}
.dashboard-stat > span:nth-child(2) > span {
  white-space: nowrap;
}
.ui-link-list > li {
  display: flex;
  gap: var(--space-4);
  justify-content: space-between;
}
.ui-link-list time {
  flex-shrink: 0;
  color: var(--color-text-secondary);
  font-size: var(--font-size-xs);
}
.dashboard-stat > svg:last-child {
  margin-left: auto;
}
.dashboard-grid {
  display: grid;
  grid-template-columns: 2fr 1fr;
  gap: var(--space-6);
  margin-bottom: var(--space-6);
}
.dashboard-resources {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: var(--space-4);
}
.dashboard-resources a {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-4);
  box-shadow: var(--shadow-inset);
  border-radius: var(--radius-control);
}
.dashboard-resources strong {
  margin-left: auto;
}
@media (max-width: 1100px) {
  .dashboard-stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
  .dashboard-resources {
    grid-template-columns: 1fr;
  }
}
@media (max-width: 700px) {
  .dashboard-grid {
    grid-template-columns: 1fr;
  }
  .dashboard-stat {
    padding: var(--space-4);
    flex-wrap: wrap;
    gap: var(--space-3);
  }
  .dashboard-stat strong {
    font-size: var(--font-size-title);
  }
  .dashboard-stat > svg:last-child {
    display: none;
  }
  .ui-link-list > li {
    flex-direction: column;
    gap: var(--space-2);
    align-items: flex-start;
  }
  .dashboard-stat__icon {
    padding: var(--space-3);
  }
}
</style>
