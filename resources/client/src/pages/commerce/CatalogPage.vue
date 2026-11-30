<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { ArrowRight, Cloud, Search, ShoppingBag } from "@lucide/vue";
import { commerce } from "@/api/commerce";
import type { Catalogue } from "@/api/commerce";
import { errorMessage } from "@/api/http";
import { money } from "@/modules/commerce/safety";
import RichText from "@/components/RichText.vue";
const data = ref<Catalogue | null>(null);
const loading = ref(false);
const error = ref("");
const category = ref<number | null>(null);
const group = ref<number | null>(null);
const search = ref("");
const currentCategory = computed(() =>
  data.value?.categories.find((item) => item.id === category.value),
);
const groups = computed(() => currentCategory.value?.groups ?? []);
const products = computed(() =>
  groups.value
    .filter((item) => group.value === null || item.id === group.value)
    .flatMap((item) => item.products)
    .filter((item) =>
      item.name.toLowerCase().includes(search.value.toLowerCase()),
    ),
);
async function load() {
  loading.value = true;
  error.value = "";
  try {
    data.value = (await commerce.catalogue()).data;
    category.value = data.value.categories[0]?.id ?? null;
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    loading.value = false;
  }
}
onMounted(load);
</script>
<template>
  <section class="catalog-page">
    <div class="ui-page-title">
      <div>
        <p class="commerce-eyebrow">PRODUCTS & SERVICES</p>
        <h1>选购产品</h1>
        <p>为您的业务选择可靠的云端服务</p>
      </div>
      <RouterLink class="ui-button" to="/cart"
        ><ShoppingBag :size="17" /> 购物车</RouterLink
      >
    </div>
    <div class="ui-card catalogue-banner">
      <Cloud :size="48" />
      <div>
        <h2>从这里，开启云上之旅</h2>
        <p>灵活配置、按需选购，产品与服务一站管理。</p>
      </div>
    </div>
    <p v-if="error" class="commerce-error" role="alert">
      {{ error }} <button class="ui-button" @click="load">重新加载</button>
    </p>
    <p v-if="loading" role="status">正在获取商品目录…</p>
    <template v-if="data">
      <div class="ui-card catalogue-filter">
        <div class="commerce-tabs" role="tablist" aria-label="商品分类">
          <button
            v-for="item in data.categories"
            :key="item.id"
            type="button"
            role="tab"
            :aria-selected="category === item.id"
            :class="['commerce-tab', { active: category === item.id }]"
            @click="
              category = item.id;
              group = null;
            "
          >
            {{ item.name }}
          </button>
        </div>
        <div class="commerce-filter-row">
          <div class="commerce-tabs">
            <button
              :class="['commerce-tab', { active: group === null }]"
              @click="group = null"
            >
              全部产品</button
            ><button
              v-for="item in groups"
              :key="item.id"
              :class="['commerce-tab', { active: group === item.id }]"
              @click="group = item.id"
            >
              {{ item.name }}
            </button>
          </div>
          <label class="commerce-search"
            ><Search :size="16" /><input
              v-model="search"
              class="ui-input"
              type="search"
              aria-label="搜索产品"
              placeholder="搜索产品"
          /></label>
        </div>
      </div>
      <div class="commerce-product-grid">
        <article
          v-for="product in products"
          :key="product.id"
          class="ui-card commerce-product"
        >
          <div class="commerce-product-icon"><Cloud :size="28" /></div>
          <h2>{{ product.name }}</h2>
          <RichText :html="product.description" />
          <div class="commerce-product-bottom">
            <p>
              <strong>{{ money(product.price, data.currency) }}</strong
              ><span v-if="product.price !== null">
                / {{ product.billingcycle_label || "起" }}</span
              >
            </p>
            <p v-if="product.stock_control" class="commerce-muted">
              {{ product.stock > 0 ? `剩余 ${product.stock} 件` : "暂时售罄" }}
            </p>
            <RouterLink
              v-if="!product.stock_control || product.stock > 0"
              class="ui-button ui-button--primary"
              :to="`/catalog/${product.id}/configure`"
              >立即选购 <ArrowRight :size="16" /></RouterLink
            ><button v-else class="ui-button" disabled>暂时售罄</button>
          </div>
        </article>
      </div>
      <div v-if="!loading && !products.length" class="ui-card commerce-empty">
        <ShoppingBag :size="36" />
        <h2>暂无可选产品</h2>
        <p>试试其他分类，或稍后再来看看。</p>
      </div>
    </template>
  </section>
</template>
<style scoped>
.commerce-eyebrow {
  font-size: 0.65rem;
  letter-spacing: 0.18em;
  color: var(--text-secondary);
  margin: 0 0 0.6rem;
}
.catalogue-banner {
  display: flex;
  align-items: center;
  gap: 1.5rem;
  padding: 2rem;
  margin-bottom: 1.5rem;
  background: var(--brand-soft);
  color: var(--brand);
}
.catalogue-banner h2 {
  margin: 0 0 0.5rem;
}
.catalogue-banner p {
  margin: 0;
  color: var(--text-secondary);
}
.catalogue-filter {
  padding: 1.1rem 1.5rem;
  margin-bottom: 1.5rem;
}
.commerce-tabs {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.commerce-tab {
  border: 0;
  border-radius: var(--radius-control);
  padding: 0.65rem 1rem;
  color: var(--text-secondary);
  background: transparent;
  cursor: pointer;
}
.commerce-tab.active {
  background: var(--brand-soft);
  color: var(--brand);
}
.commerce-filter-row {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  border-top: 1px solid var(--border);
  padding-top: 1rem;
  margin-top: 1rem;
}
.commerce-search {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}
.commerce-search .ui-input {
  width: 11rem;
}
.commerce-product-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1.5rem;
}
.commerce-product {
  display: flex;
  flex-direction: column;
  gap: 0.8rem;
  padding: 1.7rem;
}
.commerce-product h2 {
  font-size: 1.1rem;
  margin: 0.3rem 0;
}
.commerce-product-icon {
  color: var(--brand);
}
.commerce-product-bottom {
  margin-top: auto;
  padding-top: 1rem;
}
.commerce-product-bottom strong {
  font-size: 1.4rem;
  color: var(--brand);
}
.commerce-product-bottom span {
  color: var(--text-secondary);
  font-size: 0.8rem;
}
.commerce-product-bottom .ui-button {
  width: 100%;
  justify-content: center;
}
.commerce-muted {
  color: var(--text-secondary);
  font-size: 0.8rem;
}
.commerce-empty {
  text-align: center;
  padding: 4rem 1rem;
}
.commerce-error {
  color: var(--danger);
}
@media (max-width: 1100px) {
  .commerce-product-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
@media (max-width: 650px) {
  .commerce-product-grid {
    grid-template-columns: 1fr;
  }
  .commerce-filter-row {
    flex-direction: column;
  }
  .catalogue-banner {
    padding: 1.3rem;
  }
  .catalogue-banner > svg {
    display: none;
  }
}
</style>
