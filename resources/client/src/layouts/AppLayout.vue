<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import {
  Bell,
  BookOpen,
  ChevronRight,
  ChevronDown,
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
  Download,
  KeyRound,
  Megaphone,
} from "@lucide/vue";
import { useAuthStore } from "@/stores/auth";
import { useCartStore } from "@/stores/cart";
import { errorMessage } from "@/api/http";
import UiDialog from "@/components/UiDialog.vue";
import NavigationTree from "@/components/NavigationTree.vue";
import { mapNavigation } from "@/utils/navigation";
const auth = useAuthStore();
const cartSummary = useCartStore();
const route = useRoute();
const router = useRouter();
const drawerOpen = ref(false);
const collapsed = ref(false);
const userMenuOpen = ref(false);
const accountMenu = ref<HTMLElement>();
const viewport = ref(typeof window !== "undefined" ? window.innerWidth : 1440);
const mobile = computed(() => viewport.value <= 992);
const ownPageHeader = computed(() =>
  /^\/(?:dashboard|catalog(?:\/|$)|cart$)/.test(route.path),
);
function resize() {
  viewport.value = window.innerWidth;
  if (!mobile.value) drawerOpen.value = false;
}
function toggleMenu() {
  if (mobile.value) drawerOpen.value = !drawerOpen.value;
  else collapsed.value = !collapsed.value;
}
function outsideAccount(event: PointerEvent) {
  if (!accountMenu.value?.contains(event.target as Node))
    userMenuOpen.value = false;
}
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
  if (event?.defaultPrevented) return;
  if (!event || event.key === "Escape") {
    if (event && userMenuOpen.value)
      accountMenu.value
        ?.querySelector<HTMLButtonElement>(".client-user")
        ?.focus();
    drawerOpen.value = false;
    userMenuOpen.value = false;
  }
}
watch(
  () => route.fullPath,
  () => {
    drawerOpen.value = false;
    userMenuOpen.value = false;
  },
);
onMounted(() => {
  document.addEventListener("keydown", closeDrawer);
  document.addEventListener("pointerdown", outsideAccount);
  window.addEventListener("resize", resize);
  void cartSummary.load();
});
watch(
  () => auth.token,
  () => {
    cartSummary.clear();
    void cartSummary.load();
  },
);
onBeforeUnmount(() => {
  document.removeEventListener("keydown", closeDrawer);
  document.removeEventListener("pointerdown", outsideAccount);
  window.removeEventListener("resize", resize);
});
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
  <div
    :class="['client-layout', { 'is-collapsed': collapsed && !mobile }]"
    data-theme="light"
  >
    <a class="skip-link" href="#client-content">跳至页面内容</a>
    <header class="client-topbar" data-legacy-region="topbar">
      <RouterLink
        class="client-brand"
        :to="auth.isAuthenticated ? '/dashboard' : '/catalog'"
      >
        <img
          v-if="safeLogo(site?.home_logo || site?.logo)"
          :src="safeLogo(site?.home_logo || site?.logo)"
          :alt="site?.name || '智简魔方'"
        />
        <span v-else>{{ site?.name || "智简魔方" }}</span>
      </RouterLink>
      <button
        class="ui-icon-button client-menu-toggle"
        type="button"
        :aria-label="
          mobile ? '打开导航菜单' : collapsed ? '展开导航菜单' : '收起导航菜单'
        "
        :aria-expanded="mobile ? drawerOpen : !collapsed"
        aria-controls="client-sidebar"
        @click="toggleMenu"
      >
        <Menu :size="20" aria-hidden="true" />
      </button>
      <nav class="client-shortcuts" aria-label="快捷导航">
        <RouterLink to="/catalog" class="client-shortcut"
          ><Store :size="17" /><span>购买产品</span></RouterLink
        >
        <RouterLink
          v-if="auth.can('tickets')"
          to="/tickets"
          class="client-shortcut"
          ><LifeBuoy :size="17" /><span>提交工单</span></RouterLink
        >
        <RouterLink
          to="/knowledgebase"
          class="client-shortcut client-shortcut-wide"
          ><BookOpen :size="17" /><span>帮助中心</span></RouterLink
        >
      </nav>
      <div class="client-account">
        <RouterLink
          v-if="auth.can('invoices')"
          to="/transactions"
          class="ui-icon-button client-shortcut-wide"
          aria-label="交易流水"
          ><Wallet :size="20"
        /></RouterLink>
        <RouterLink
          to="/cart"
          class="ui-icon-button client-notification"
          :aria-label="`购物车${cartSummary.count === null ? '' : `，${cartSummary.count} 件商品`}`"
        >
          <ShoppingCart :size="20" /><span
            v-if="cartSummary.count"
            class="client-unread"
            >{{ cartSummary.count > 99 ? "99+" : cartSummary.count }}</span
          >
        </RouterLink>
        <RouterLink
          v-if="auth.isAuthenticated"
          to="/messages"
          class="ui-icon-button client-notification"
          :aria-label="`站内消息，${auth.bootstrap?.unread.total || 0} 条未读`"
        >
          <Bell :size="20" /><span
            v-if="auth.bootstrap?.unread.total"
            class="client-unread"
            >{{
              auth.bootstrap.unread.total > 99
                ? "99+"
                : auth.bootstrap.unread.total
            }}</span
          >
        </RouterLink>
        <div
          v-if="auth.isAuthenticated"
          ref="accountMenu"
          class="client-account-menu"
        >
          <button
            type="button"
            class="client-user"
            :aria-expanded="userMenuOpen"
            aria-controls="client-account-dropdown"
            @click="userMenuOpen = !userMenuOpen"
          >
            <img
              class="client-avatar"
              :src="
                safeLogo(auth.user?.avatar) ||
                '/themes/clientarea/QRuser/assets/images/avatar.svg'
              "
              alt=""
            />
            <span class="client-username">{{
              auth.user?.username || "用户"
            }}</span
            ><ChevronDown :size="14" />
          </button>
          <div
            v-if="userMenuOpen"
            id="client-account-dropdown"
            class="client-account-dropdown"
          >
            <RouterLink v-if="auth.can('profile')" to="/profile"
              ><UserRound :size="16" />个人资料</RouterLink
            >
            <RouterLink v-if="auth.can('profile')" to="/security"
              ><ShieldCheck :size="16" />账号安全</RouterLink
            >
            <RouterLink v-if="auth.can('invoices')" to="/billing"
              ><CreditCard :size="16" />我的账单</RouterLink
            >
            <button type="button" :disabled="loggingOut" @click="logout">
              <LogOut :size="16" />退出登录
            </button>
          </div>
        </div>
        <RouterLink
          v-else
          :to="{ name: 'login' }"
          class="ui-button ui-button-primary ui-button-small"
          >登录</RouterLink
        >
      </div>
    </header>
    <aside
      v-if="!mobile"
      id="client-sidebar"
      class="client-sidebar"
      aria-label="主导航"
      data-legacy-region="sidebar"
    >
      <nav class="client-navigation">
        <NavigationTree
          v-if="auth.bootstrap?.navigation.length"
          :items="customNavigation"
          :collapsed="collapsed"
        />
        <template v-else
          ><section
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
              :title="collapsed ? item.title : undefined"
            >
              <component
                :is="item.icon"
                :size="18"
                aria-hidden="true"
              /><span>{{ item.title }}</span>
            </RouterLink>
          </section></template
        >
      </nav>
    </aside>
    <UiDialog v-model:open="drawerOpen" title="导航" placement="drawer">
      <nav
        id="client-sidebar"
        class="client-navigation client-navigation-mobile"
        aria-label="主导航"
      >
        <NavigationTree
          v-if="auth.bootstrap?.navigation.length"
          :items="customNavigation"
        />
        <template v-else
          ><section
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
          </section></template
        >
      </nav>
    </UiDialog>
    <main id="client-content" class="client-content" tabindex="-1">
      <div v-if="!ownPageHeader" class="client-breadcrumb">
        <span>用户中心</span
        ><ChevronRight :size="13" aria-hidden="true" /><span>{{
          breadcrumb
        }}</span>
      </div>
      <p v-if="logoutError" class="ui-feedback ui-feedback-error" role="alert">
        {{ logoutError }}
      </p>
      <RouterView />
      <footer class="client-footer">{{ site?.name || "智简魔方" }}</footer>
    </main>
  </div>
</template>
<style scoped>
.client-layout {
  display: flex;
  flex-direction: column;
  min-height: 100dvh;
}
.skip-link {
  position: fixed;
  left: 16px;
  top: -100px;
  z-index: var(--z-toast);
  padding: 12px 20px;
  background: var(--color-surface);
  box-shadow: var(--shadow-floating);
  border-radius: var(--radius-control);
}
.skip-link:focus {
  top: 12px;
}
.client-topbar {
  height: var(--topbar-height);
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 0 24px 0 0;
  position: fixed;
  inset: 0 0 auto;
  z-index: var(--z-topbar);
  background: var(--color-glass-topbar);
  border-bottom: 1px solid var(--color-glass-border);
  -webkit-backdrop-filter: blur(var(--glass-blur));
  backdrop-filter: blur(var(--glass-blur));
}
.client-brand {
  width: var(--sidebar-width);
  padding: 16px 24px;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  color: var(--color-brand);
  font-size: var(--font-size-title);
  font-weight: var(--font-weight-bold);
  transition: width var(--duration-fast);
}
.client-topbar:hover,
.client-topbar:focus-within {
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}
.client-brand img {
  max-height: 32px;
  max-width: 100%;
  object-fit: contain;
}
.client-shortcuts {
  display: flex;
  align-items: center;
  gap: 24px;
}
.client-shortcut {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--color-text);
  font-size: 13px;
  white-space: nowrap;
}
.client-shortcut:hover {
  color: var(--color-brand);
}
.client-account {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: 12px;
}
.client-account-menu {
  position: relative;
}
.client-user {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--color-text);
  padding: 0;
  border: 0;
  background: transparent;
}
.client-avatar {
  width: 36px;
  height: 36px;
  object-fit: cover;
  display: grid;
  place-items: center;
  background: var(--color-brand-subtle);
  color: var(--color-brand);
  border-radius: 50%;
}
.client-username {
  max-width: 110px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  font-size: 13px;
}
.client-account-dropdown {
  position: absolute;
  right: 0;
  top: calc(100% + 15px);
  width: 170px;
  padding: 8px 0;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-control);
  background: var(--color-surface);
  box-shadow: var(--shadow-floating);
  z-index: var(--z-dropdown);
}
.client-account-dropdown a,
.client-account-dropdown button {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 18px;
  width: 100%;
  border: 0;
  background: transparent;
  color: var(--color-text);
  text-align: left;
  font-size: 13px;
}
.client-account-dropdown a:hover,
.client-account-dropdown button:hover {
  background: var(--color-surface-hover);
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
  padding: 0 4px;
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
  box-shadow: var(--shadow-card);
  z-index: 30;
  transition: width var(--duration-fast);
}
.client-navigation {
  padding: 10px 0;
  flex: 1;
}
.client-nav-section {
  margin-bottom: 12px;
}
.client-nav-section h2 {
  font-size: 12px;
  font-weight: 400;
  color: var(--color-text-muted);
  padding: 10px 20px 5px;
}
.client-nav-item {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: 44px;
  padding: 12px 20px;
  color: var(--color-text);
  font-size: 14px;
  white-space: nowrap;
}
.client-nav-item:hover,
.client-nav-item.router-link-active {
  color: var(--color-brand);
  background: var(--color-nav-active);
}
/* Short pages used to leave the footer floating mid-viewport; shell + content
   are flex columns so the footer sticks to the bottom while long pages scroll. */
.client-content {
  display: flex;
  flex: 1 0 auto;
  flex-direction: column;
  margin-left: var(--content-offset);
  padding: calc(var(--topbar-height) + 20px) 24px 0;
  min-height: 100dvh;
  outline: none;
  transition: margin-left var(--duration-fast);
}
.client-content > :not(.client-footer) {
  flex-shrink: 0;
}
.client-footer {
  margin-top: auto;
}
.client-breadcrumb {
  display: flex;
  gap: 8px;
  align-items: center;
  color: var(--color-text-secondary);
  font-size: 12px;
  margin-bottom: 20px;
}
.client-footer {
  padding: 32px 0 20px;
  font-size: 12px;
  color: var(--color-text-secondary);
  text-align: center;
}
.is-collapsed .client-brand,
.is-collapsed .client-sidebar {
  width: var(--sidebar-collapsed-width);
}
.is-collapsed .client-brand {
  padding: 16px 8px;
  overflow: hidden;
}
.is-collapsed .client-content {
  margin-left: var(--sidebar-collapsed-width);
}
.is-collapsed .client-sidebar {
  overflow: visible;
}
.is-collapsed .client-nav-section h2,
.is-collapsed .client-nav-item span {
  display: none;
}
.is-collapsed .client-nav-item {
  justify-content: center;
  padding-inline: 12px;
}
@media (max-width: 1100px) {
  .client-shortcut-wide {
    display: none;
  }
  .client-shortcuts {
    gap: 16px;
  }
}
@media (max-width: 992px) {
  .client-topbar {
    gap: 8px;
    padding: 0 12px;
  }
  .client-brand {
    width: auto;
    max-width: 170px;
    padding: 12px 0;
    font-size: 16px;
  }
  .client-brand img {
    max-width: 140px;
  }
  .client-menu-toggle {
    order: -1;
  }
  .client-shortcuts {
    display: none;
  }
  .client-account {
    gap: 8px;
  }
  .client-username {
    display: none;
  }
  .client-content {
    margin-left: 0;
    padding: calc(var(--topbar-height) + 20px) 12px 0;
  }
  .client-navigation-mobile {
    padding: 0;
  }
}
@media (max-width: 390px) {
  .client-brand {
    max-width: 105px;
    font-size: 13px;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
  }
  .client-brand img {
    max-width: 100px;
  }
}
</style>
