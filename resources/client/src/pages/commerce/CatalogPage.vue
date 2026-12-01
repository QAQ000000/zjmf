<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Search, ShoppingBag } from "@lucide/vue";
import { commerce } from "@/api/commerce";
import type { Catalogue, CatalogueProduct } from "@/api/commerce";
import { errorMessage } from "@/api/http";
import { money } from "@/modules/commerce/safety";
import PageHeader from "@/components/PageHeader.vue";
import RichText from "@/components/RichText.vue";
const route = useRoute(),
  router = useRouter();
const data = ref<Catalogue | null>(null),
  loading = ref(false),
  error = ref("");
const search = ref("");
const category = computed(
  () =>
    data.value?.categories.find(
      (item) => String(item.id) === route.query.fid,
    ) ?? data.value?.categories[0],
);
const groups = computed(() => category.value?.groups ?? []);
const group = computed(
  () =>
    groups.value.find((item) => String(item.id) === route.query.gid) ??
    groups.value[0],
);
const products = computed(() =>
  (group.value?.products ?? []).filter((item) =>
    item.name.toLowerCase().includes(search.value.toLowerCase()),
  ),
);
function select(fid: number, gid?: number) {
  return router.push({
    query: {
      ...route.query,
      fid: String(fid),
      gid: gid === undefined ? undefined : String(gid),
    },
  });
}
function discount(product: CatalogueProduct) {
  const original = Number(product.original_price),
    price = Number(product.price);
  return product.price !== null &&
    Number.isFinite(original) &&
    original > 0 &&
    price < original
    ? Math.round((1 - price / original) * 100)
    : 0;
}
async function load() {
  loading.value = true;
  error.value = "";
  try {
    data.value = (await commerce.catalogue()).data;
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
    <PageHeader title="选购产品" />
    <p v-if="error" class="commerce-error" role="alert">
      {{ error }} <button class="ui-button" @click="load">重新加载</button>
    </p>
    <p v-if="loading" role="status">正在获取商品目录…</p>
    <template v-if="data">
      <nav class="product-navigation" aria-label="产品导航">
        <div class="product-navigation-rail"><span>产品导航</span></div>
        <div class="product-navigation-rows">
          <div class="product-navigation-row">
            <span class="product-navigation-label">分类：</span>
            <div class="product-navigation-options">
              <button
                v-for="item in data.categories"
                :key="item.id"
                :class="{ active: category?.id === item.id }"
                :aria-pressed="category?.id === item.id"
                @click="select(item.id)"
              >
                {{ item.name }}
              </button>
            </div>
            <div class="catalog-tools">
              <label class="catalog-search"
                ><Search :size="15" /><input
                  v-model="search"
                  type="search"
                  aria-label="搜索产品"
                  placeholder="搜索产品"
               class="ui-input" /></label>
              <RouterLink class="ui-button" to="/cart" aria-label="购物车"
                ><ShoppingBag :size="16" /><span class="cart-label"
                  >购物车</span
                ></RouterLink
              >
            </div>
          </div>
          <div class="product-navigation-row">
            <span class="product-navigation-label">产品：</span>
            <div class="product-navigation-options">
              <button
                v-for="item in groups"
                :key="item.id"
                :class="{ active: group?.id === item.id }"
                :aria-pressed="group?.id === item.id"
                @click="select(category!.id, item.id)"
              >
                {{ item.name }}
              </button>
            </div>
          </div>
          <div
            v-if="group?.tagline || search"
            class="product-navigation-row product-introduction"
          >
            <span class="product-navigation-label">介绍：</span>
            <div>
              <p v-if="search">产品：{{ products.length }} 个</p>
              <template v-else
                ><p>{{ group?.headline }}</p>
                <p>{{ group?.tagline }}</p></template
              >
            </div>
          </div>
        </div>
      </nav>
      <div class="commerce-product-grid">
        <article
          v-for="product in products"
          :key="product.id"
          class="commerce-product"
        >
          <span v-if="product.stock_control" class="product-stock"
            >库存：{{ product.stock }}</span
          >
          <h2>{{ product.name }}</h2>
          <div
            :class="[
              'product-prices',
              { 'product-prices--discounted': discount(product) },
            ]"
          >
            <template v-if="discount(product)"
              ><span class="product-discount"
                >{{ discount(product) }}%折扣</span
              >
              <p class="product-current">
                <strong>{{ money(product.price, data.currency) }}</strong
                ><span> / {{ product.billingcycle_label || "起" }}</span>
              </p>
              <p class="product-original">
                原价：<del>{{
                  money(product.original_price, data.currency)
                }}</del>
                / {{ product.billingcycle_label }}
              </p>
              <p class="product-savings">
                立省：{{
                  money(
                    Number(product.original_price) - Number(product.price),
                    data.currency,
                  )
                }}
              </p>
            </template>
            <p v-else class="product-current">
              <strong>{{ money(product.price, data.currency) }}</strong
              ><span v-if="product.price !== null">
                / {{ product.billingcycle_label || "起" }}</span
              >
            </p>
            <p v-if="product.trial" class="product-trial">
              试用价格：<strong>{{
                money(product.trial.price, data.currency)
              }}</strong>
              / {{ product.trial.duration }}
              {{ product.trial.unit === "hour" ? "小时" : "天" }}
            </p>
          </div>
          <RichText class="product-description" :html="product.description" />
          <template v-if="product.stock_control && product.stock <= 0"
            ><img
              class="product-saleout"
              :src="'/themes/cart/qrccart/assets/img/saleout.svg'"
              alt="已售罄"
            /><button class="ui-button product-buy" disabled>
              产品已售罄
            </button></template
          >
          <RouterLink
            v-else
            class="ui-button product-buy"
            :to="{
              path: `/catalog/${product.id}/configure`,
              query: { fid: String(category!.id), gid: String(group!.id) },
            }"
            >立即购买</RouterLink
          >
        </article>
      </div>
      <div v-if="!loading && !products.length" class="commerce-empty">
        <img :src="'/themes/cart/qrccart/assets/img/empty.svg'" alt="" />
        <p>未查询到该区域下的相关产品</p>
      </div>
    </template>
  </section>
</template>
<style scoped>
.catalog-tools {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  gap: 12px;
  margin-left: auto;
  flex-shrink: 0;
}
.catalog-search {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--text-secondary);
}
.catalog-search input {
  width: 150px;
  border: 0;
  border-bottom: 1px solid var(--border);
  background: transparent;
  padding: 8px;
  color: var(--text-primary);
}
.product-navigation {
  display: flex;
  background: var(--color-surface);
  border: 1px solid var(--border);
  margin-bottom: 16px;
  min-height: 150px;
}
.product-navigation-rail {
  width: 50px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  background: var(--color-neutral-subtle);
  color: var(--color-text-muted);
}
.product-navigation-rail span {
  writing-mode: vertical-rl;
  font-size: 14px;
  letter-spacing: 2px;
}
.product-navigation-rows {
  flex: 1;
  min-width: 0;
  padding: 32px 0 16px;
  margin: 10px 0 15px;
}
.product-navigation-row {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 30px;
  margin-bottom: 8px;
  padding: 10px 20px;
  border: 1px solid var(--color-surface);
}
.product-navigation-row:last-child {
  margin-bottom: 0;
}
.product-navigation-label {
  width: 60px;
  flex-shrink: 0;
  color: var(--text-secondary);
}
.product-navigation-options {
  flex: 1;
  display: flex;
  flex-wrap: wrap;
}
.product-navigation-options button {
  height: 40px;
  min-width: 130px;
  padding: 0 10px;
  border: 1px solid var(--color-border-strong);
  margin-left: -1px;
  margin-bottom: 3px;
  font-size: 12px;
  background: var(--color-surface);
  color: var(--text-primary);
  cursor: pointer;
}
.product-navigation-options button.active,
.product-navigation-options button:hover {
  color: var(--color-on-brand);
  background: var(--brand);
  border-color: var(--brand);
}
.product-introduction p {
  margin: 0;
}
.commerce-product-grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 24px;
}
.commerce-product {
  position: relative;
  display: flex;
  flex-direction: column;
  padding: 40px;
  margin-bottom: 8px;
  background: var(--color-surface);
  border: 1px solid var(--color-edge-highlight);
  border-radius: var(--radius-panel);
  box-shadow: 0 3px 10px var(--color-shadow);
  min-width: 0;
}
.commerce-product h2 {
  font-size: 22px;
  font-weight: 600;
  margin: 0;
  line-height: 1.5;
  color: var(--color-text-strong);
  overflow-wrap: anywhere;
}
.product-stock {
  position: absolute;
  top: 4px;
  right: 16px;
  padding: 2px 10px;
  border-radius: var(--radius-sm);
  background: var(--brand-soft);
  color: var(--brand);
  font-size: 12px;
  line-height: 24px;
}
.product-prices {
  position: relative;
}
.product-prices p {
  margin: 0;
}
.product-current {
  line-height: 30px;
  margin-bottom: 8px !important;
}
.product-prices--discounted .product-current strong {
  font-size: 20px;
  color: var(--color-sale-price);
  font-weight: 700;
}
.product-prices--discounted .product-current span {
  font-size: 14px;
}
.product-original {
  padding: 2px 0;
  margin-bottom: 6px !important;
  line-height: 19.5px;
}
.product-current strong {
  font-size: 26px;
  color: var(--danger);
}
.product-current span,
.product-original {
  font-size: 12px;
  color: var(--text-secondary);
}
.product-discount {
  position: absolute;
  top: -8px;
  right: -8px;
  display: inline-block;
  font-size: 12px;
  padding: 3px 8px;
  border-radius: 12px;
  color: var(--color-on-brand);
  background: var(--color-sale-price);
}
.product-original del {
  text-decoration-color: var(--text-secondary);
}
.product-savings {
  display: inline-block;
  padding: 4px 8px;
  margin-top: 4px !important;
  border-radius: var(--radius-control);
  font-size: 12px;
  line-height: 19.5px;
  color: var(--color-on-brand);
  background: linear-gradient(
    135deg,
    var(--color-savings-start),
    var(--color-savings-end)
  );
}
.product-trial {
  font-size: 12px;
  color: var(--text-secondary);
}
.product-trial strong {
  color: var(--brand);
}
.product-description {
  border-top: 1px solid var(--border);
  padding-top: 24px;
  margin-bottom: 32px;
  font-size: 16px;
  flex: 1;
}
.product-description :deep(ul) {
  list-style: none;
  padding: 0;
  margin: 0;
}
.product-description :deep(li) {
  line-height: 30px;
}
.product-buy {
  width: 100%;
  min-height: 38px;
  justify-content: center;
  color: var(--brand);
  border-color: var(--brand);
  border-radius: var(--radius-sm);
  padding: 0 8px;
}
.product-saleout {
  position: absolute;
  width: 50px;
  right: 20px;
  top: 35px;
}
.commerce-empty {
  text-align: center;
  padding: 40px 16px;
}
.commerce-empty img {
  width: 130px;
}
.commerce-error {
  color: var(--danger);
}
@media (max-width: 1200px) {
  .commerce-product {
    padding: 28px 20px;
  }
}
@media (max-width: 750px) {
  .product-navigation-rail {
    display: none;
  }
  .product-navigation-rows {
    padding: 32px 0 16px;
  }
  .product-navigation-row {
    padding: 10px;
    gap: 8px;
  }
  .product-navigation-label {
    width: 42px;
  }
  .catalog-tools {
    gap: 4px;
  }
  .catalog-search {
    gap: 4px;
  }
  .catalog-search input {
    width: 75px;
    padding: 4px;
  }
  .catalog-tools .ui-button {
    min-height: 30px;
    padding: 4px 6px;
  }
  .cart-label {
    display: none;
  }
  .product-navigation-options button {
    min-width: 80px;
    height: 30px;
  }
}
@media (max-width: 575px) {
  .commerce-product-grid {
    grid-template-columns: 1fr;
    gap: 16px;
  }
  .product-navigation-options {
    flex: 1;
  }
  .product-navigation-options button {
    width: 50%;
    min-width: 0;
  }
  .commerce-product {
    padding: 40px;
  }
}
</style>
