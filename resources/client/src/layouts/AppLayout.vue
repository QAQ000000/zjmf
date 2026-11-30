<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
  Bell,
  BookOpen,
  ChevronRight,
  CreditCard,
  FileCheck2,
  FileText,
  Gift,
  LayoutDashboard,
  LifeBuoy,
  LogOut,
  Menu,
  MessageSquare,
  Package,
  ScrollText,
  Settings,
  ShieldCheck,
  ShoppingCart,
  Store,
  UserRound,
  Users,
  Wallet,
  X,
  Download,
  KeyRound,
  Megaphone,
} from "@lucide/vue";
import { useAuthStore } from "@/stores/auth";
import { useCartStore } from "@/stores/cart";
import { errorMessage } from "@/api/http";
import NavigationTree from "@/components/NavigationTree.vue";
import { mapNavigation } from "@/utils/navigation";
const auth = useAuthStore();
const cartSummary = useCartStore();
const route = useRoute();
const router = useRouter();
const drawerOpen = ref(false);
const logoutError = ref("");
const loggingOut = ref(false);
const site = computed(() => auth.bootstrap?.site);
const customNavigation = computed(() =>
  mapNavigation(auth.bootstrap?.navigation ?? [], auth.can),
);
const sections = computed(() =>
  [
    {
      title: "控制台",
      items: [
        {
          path: "/dashboard",
          title: "总览",
          icon: LayoutDashboard,
          allowed: auth.isAuthenticated,
        },
        { path: "/catalog", title: "购买产品", icon: Store, allowed: true },
        {
          path: "/services",
          title: "我的服务",
          icon: Package,
          allowed: auth.can("products"),
        },
        {
          path: "/transfers",
          title: "产品转移",
          icon: Package,
          allowed: auth.can("manageproducts"),
        },
        { path: "/cart", title: "购物车", icon: ShoppingCart, allowed: true },
      ],
    },
    {
      title: "财务中心",
      items: [
        {
          path: "/billing",
          title: "我的账单",
          icon: CreditCard,
          allowed: auth.can("invoices"),
        },
        {
          path: "/balance/add",
          title: "账户充值",
          icon: Wallet,
          allowed: auth.can("invoices"),
        },
        {
          path: "/transactions",
          title: "交易流水",
          icon: ScrollText,
          allowed: auth.can("invoices"),
        },
        {
          path: "/invoices",
          title: "发票管理",
          icon: FileText,
          allowed: auth.can("invoices"),
        },
        {
          path: "/contracts",
          title: "合同管理",
          icon: FileCheck2,
          allowed: auth.can("profile"),
        },
      ],
    },
    {
      title: "服务支持",
      items: [
        {
          path: "/tickets",
          title: "支持工单",
          icon: MessageSquare,
          allowed: auth.can("tickets"),
        },
        {
          path: "/knowledgebase",
          title: "帮助中心",
          icon: BookOpen,
          allowed: true,
        },
        {
          path: "/downloads",
          title: "资源下载",
          icon: Download,
          allowed: true,
        },
        { path: "/news", title: "公告资讯", icon: Megaphone, allowed: true },
      ],
    },
    {
      title: "账号管理",
      items: [
        {
          path: "/profile",
          title: "个人资料",
          icon: UserRound,
          allowed: auth.can("profile"),
        },
        {
          path: "/contacts",
          title: "联系人管理",
          icon: Users,
          allowed: auth.can("contacts"),
        },
        {
          path: "/security",
          title: "账号安全",
          icon: ShieldCheck,
          allowed: auth.can("profile"),
        },
        {
          path: "/verification",
          title: "实名认证",
          icon: FileCheck2,
          allowed: auth.can("profile"),
        },
        {
          path: "/affiliates",
          title: "推广联盟",
          icon: Gift,
          allowed: auth.can("affiliates"),
        },
        {
          path: "/api",
          title: "API 管理",
          icon: KeyRound,
          allowed: auth.can("profile") && auth.bootstrap?.auth.contact_id === 0,
        },
        {
          path: "/messages",
          title: "站内消息",
          icon: Bell,
          allowed: auth.isAuthenticated,
        },
        {
          path: "/logs",
          title: "操作日志",
          icon: Settings,
          allowed: auth.can("profile"),
        },
      ],
    },
  ]
    .map((section) => ({
      ...section,
      items: section.items.filter((item) => item.allowed),
    }))
    .filter((section) => section.items.length),
);
const breadcrumb = computed(() => String(route.meta.title ?? "用户中心"));
function safeLogo(input: unknown) {
  return typeof input === "string" &&
    (/^\/(?!\/)/.test(input) || /^https?:\/\//i.test(input))
    ? input
    : "";
}
function closeDrawer(event?: KeyboardEvent) {
  if (!event || event.key === "Escape") drawerOpen.value = false;
}
watch(
  () => route.fullPath,
  () => {
    drawerOpen.value = false;
  },
);
onMounted(() => {
  document.addEventListener("keydown", closeDrawer);
  void cartSummary.load();
});
watch(
  () => auth.token,
  () => {
    cartSummary.clear();
    void cartSummary.load();
  },
);
onBeforeUnmount(() => document.removeEventListener("keydown", closeDrawer));
async function logout() {
  if (loggingOut.value) return;
  loggingOut.value = true;
  logoutError.value = "";
  try {
    await auth.logout();
    await router.push({ name: "login" });
  } catch (failure) {
    logoutError.value = errorMessage(failure);
  } finally {
    loggingOut.value = false;
  }
}
</script>
<template>
  <div class="client-layout" data-theme="light">
    <a class="skip-link" href="#client-content">跳至页面内容</a>
    <header class="client-topbar">
      <RouterLink
        class="client-brand"
        :to="auth.isAuthenticated ? '/dashboard' : '/catalog'"
      >
        <img
          v-if="safeLogo(site?.logo)"
          :src="safeLogo(site?.logo)"
          :alt="site?.name || '智简魔方'"
        />
        <span v-else>{{ site?.name || "智简魔方" }}</span>
      </RouterLink>
      <button
        class="ui-icon-button client-menu-toggle"
        type="button"
        aria-label="打开导航菜单"
        :aria-expanded="drawerOpen"
        aria-controls="client-sidebar"
        @click="drawerOpen = !drawerOpen"
      >
        <Menu :size="21" aria-hidden="true" />
      </button>
      <nav class="client-shortcuts" aria-label="快捷导航">
        <RouterLink to="/catalog" class="client-shortcut"
          ><Store :size="17" aria-hidden="true" /><span
            >购买产品</span
          ></RouterLink
        >
        <RouterLink
          to="/knowledgebase"
          class="client-shortcut client-shortcut-wide"
          ><LifeBuoy :size="17" aria-hidden="true" /><span
            >帮助</span
          ></RouterLink
        >
      </nav>
      <div class="client-account">
        <RouterLink
          to="/cart"
          class="ui-icon-button"
          :aria-label="`购物车${cartSummary.count === null ? '' : `，${cartSummary.count} 件商品`}`"
          ><ShoppingCart :size="20" aria-hidden="true" />
          <span v-if="cartSummary.count" class="client-cart-count">{{
            cartSummary.count > 99 ? "99+" : cartSummary.count
          }}</span>
        </RouterLink>
        <RouterLink
          v-if="auth.isAuthenticated"
          to="/messages"
          class="ui-icon-button client-notification"
          :aria-label="`站内消息，${auth.bootstrap?.unread.total || 0} 条未读`"
          ><Bell :size="20" aria-hidden="true" /><span
            v-if="auth.bootstrap?.unread.total"
            class="client-unread"
            >{{
              auth.bootstrap.unread.total > 99
                ? "99+"
                : auth.bootstrap.unread.total
            }}</span
          ></RouterLink
        >
        <template v-if="auth.isAuthenticated">
          <RouterLink
            :to="auth.can('profile') ? '/profile' : '/dashboard'"
            class="client-user"
          >
            <span class="client-avatar" aria-hidden="true">{{
              (auth.user?.username || "用户").slice(0, 1)
            }}</span
            ><span class="client-username">{{
              auth.user?.username || "用户"
            }}</span>
          </RouterLink>
          <button
            class="ui-icon-button"
            type="button"
            :disabled="loggingOut"
            aria-label="退出登录"
            @click="logout"
          >
            <LogOut :size="18" aria-hidden="true" />
          </button>
        </template>
        <RouterLink
          v-else
          :to="{ name: 'login' }"
          class="ui-button ui-button-primary ui-button-small"
          >登录</RouterLink
        >
      </div>
    </header>
    <button
      v-if="drawerOpen"
      class="client-sidebar-overlay"
      aria-label="关闭导航菜单"
      @click="closeDrawer()"
    />
    <aside
      id="client-sidebar"
      :class="['client-sidebar', { 'is-open': drawerOpen }]"
      aria-label="主导航"
    >
      <div class="client-sidebar-mobile-title">
        <span>{{ site?.name || "用户中心" }}</span
        ><button
          type="button"
          class="ui-icon-button"
          aria-label="关闭导航菜单"
          @click="closeDrawer()"
        >
          <X :size="20" aria-hidden="true" />
        </button>
      </div>
      <nav class="client-navigation">
        <NavigationTree
          v-if="auth.bootstrap?.navigation.length"
          :items="customNavigation"
        />
        <template v-else>
          <section
            v-for="section in sections"
            :key="section.title"
            class="client-nav-section"
          >
            <h2>{{ section.title }}</h2>
            <RouterLink
              v-for="item in section.items"
              :key="item.path"
              :to="item.path"
              class="client-nav-item"
              ><component
                :is="item.icon"
                :size="18"
                aria-hidden="true"
              /><span>{{ item.title }}</span></RouterLink
            >
          </section>
        </template>
      </nav>
      <div class="client-sidebar-footer">
        {{ site?.name || "智简魔方" }}<br /><span>用户中心与商城</span>
      </div>
    </aside>
    <main id="client-content" class="client-content" tabindex="-1">
      <div class="client-breadcrumb">
        <span>用户中心</span
        ><ChevronRight :size="13" aria-hidden="true" /><span>{{
          breadcrumb
        }}</span>
      </div>
      <p v-if="logoutError" class="ui-feedback ui-feedback-error" role="alert">
        {{ logoutError }}
      </p>
      <RouterView />
      <footer class="client-footer">
        {{ site?.name || "智简魔方" }} · 为您提供稳定可靠的服务
      </footer>
    </main>
  </div>
</template>
<style scoped>
.client-layout {
  min-height: 100dvh;
}
.skip-link {
  position: fixed;
  left: var(--space-4);
  top: -100px;
  z-index: var(--z-dialog);
  padding: var(--space-3) var(--space-5);
  background: var(--color-surface);
  box-shadow: var(--shadow-floating);
  border-radius: var(--radius-control);
}
.skip-link:focus {
  top: var(--space-3);
}
.client-topbar {
  height: var(--topbar-height);
  display: flex;
  align-items: center;
  gap: var(--space-4);
  padding: 0 var(--space-6) 0 0;
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: var(--z-topbar);
  background: var(--color-glass-topbar);
  border-bottom: 1px solid var(--color-glass-border);
  -webkit-backdrop-filter: blur(var(--glass-blur));
  backdrop-filter: blur(var(--glass-blur));
}
.client-brand {
  width: var(--sidebar-width);
  padding: var(--space-4) var(--space-6);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  color: var(--color-brand);
  font-size: var(--font-size-title);
  font-weight: var(--font-weight-bold);
}
.client-brand img {
  max-height: 32px;
  object-fit: contain;
}
.client-shortcuts {
  display: flex;
  align-items: center;
  gap: var(--space-6);
}
.client-shortcut {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  color: var(--color-text);
  font-size: var(--font-size-sm);
  white-space: nowrap;
}
.client-shortcut:hover {
  color: var(--color-brand);
}
.client-account {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: var(--space-2);
}
.client-user {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  color: var(--color-text);
}
.client-avatar {
  width: 34px;
  height: 34px;
  display: grid;
  place-items: center;
  background: var(--color-brand-subtle);
  color: var(--color-brand);
  border: 1px solid var(--color-glass-border);
  border-radius: 50%;
}
.client-username {
  max-width: 110px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  font-size: var(--font-size-sm);
}
.client-cart-count {
  font-size: var(--font-size-xs);
  color: var(--color-brand);
}
.client-notification {
  position: relative;
}
.client-unread {
  position: absolute;
  top: 0;
  right: 0;
  border-radius: var(--radius-pill);
  color: var(--color-on-brand);
  background: var(--color-danger);
  padding: 0 var(--space-1);
  font-size: 10px;
  min-width: 15px;
  text-align: center;
}
.client-sidebar {
  position: fixed;
  top: var(--topbar-height);
  bottom: 0;
  left: 0;
  width: var(--sidebar-width);
  display: flex;
  flex-direction: column;
  overflow-y: auto;
  background: var(--surface-gradient);
  border-right: 1px solid var(--color-edge-highlight);
  box-shadow: 8px 8px 20px 0 var(--color-shadow);
  z-index: 30;
}
.client-navigation {
  padding: var(--space-4) var(--space-3);
  flex: 1;
}
.client-nav-section {
  margin-bottom: var(--space-3);
}
.client-nav-section h2 {
  font-size: var(--font-size-xs);
  font-weight: var(--font-weight-normal);
  color: var(--color-text-muted);
  padding: var(--space-3) var(--space-4) var(--space-2);
}
.client-nav-item {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: 11px var(--space-4);
  margin: 2px 0;
  color: var(--color-text);
  font-size: var(--font-size-sm);
  border-radius: var(--radius-control);
  transition:
    background var(--duration-fast),
    color var(--duration-fast);
}
.client-nav-item:hover {
  color: var(--color-brand);
  background: var(--color-surface);
}
.client-nav-item.router-link-active {
  color: var(--color-brand);
  background: var(--color-brand-subtle);
  font-weight: var(--font-weight-medium);
}
.client-sidebar-footer {
  padding: var(--space-5) var(--space-6);
  color: var(--color-text-secondary);
  font-size: var(--font-size-xs);
  border-top: 1px solid var(--color-border);
}
.client-sidebar-footer span {
  color: var(--color-text-muted);
}
.client-content {
  margin-left: var(--sidebar-width);
  padding: calc(var(--topbar-height) + 24px) var(--space-6) 0;
  min-height: 100dvh;
  outline: none;
}
.client-breadcrumb {
  display: flex;
  gap: var(--space-2);
  align-items: center;
  color: var(--color-text-secondary);
  font-size: var(--font-size-xs);
  margin-bottom: var(--space-5);
}
.client-footer {
  padding: var(--space-7) 0 var(--space-5);
  font-size: var(--font-size-xs);
  color: var(--color-text-secondary);
  text-align: center;
}
.client-menu-toggle,
.client-sidebar-mobile-title,
.client-sidebar-overlay {
  display: none;
}
@media (max-width: 1050px) {
  .client-shortcut-wide {
    display: none;
  }
  .client-username {
    max-width: 80px;
  }
}
@media (max-width: 900px) {
  .client-topbar {
    gap: var(--space-2);
    padding: 0 var(--space-3);
  }
  .client-brand {
    width: auto;
    max-width: 170px;
    padding: var(--space-3) 0;
    font-size: var(--font-size-section);
  }
  .client-brand img {
    max-width: 140px;
  }
  .client-menu-toggle {
    display: flex;
    order: -1;
  }
  .client-shortcuts {
    display: none;
  }
  .client-account {
    gap: var(--space-1);
  }
  .client-username {
    display: none;
  }
  .client-sidebar {
    top: 0;
    transform: translateX(-100%);
    visibility: hidden;
    transition: transform var(--duration-normal);
    z-index: var(--z-sidebar);
  }
  .client-sidebar.is-open {
    transform: translateX(0);
    visibility: visible;
  }
  .client-sidebar-mobile-title {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--space-3) var(--space-4);
    min-height: var(--topbar-height);
    color: var(--color-text-strong);
  }
  .client-sidebar-overlay {
    display: block;
    position: fixed;
    inset: 0;
    background: var(--color-overlay);
    border: 0;
    border-radius: 0;
    z-index: var(--z-overlay);
  }
  .client-content {
    margin-left: 0;
    padding-right: var(--space-4);
    padding-left: var(--space-4);
  }
}
@media (max-width: 390px) {
  .client-brand {
    max-width: 105px;
    font-size: var(--font-size-base);
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
  }
  .client-brand img {
    max-width: 100px;
  }
}
</style>
