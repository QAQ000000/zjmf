<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { onBeforeUnmount, ref, watch } from "vue";
import { request, errorMessage } from "@/api/http";
import { useAuthStore } from "@/stores/auth";
import ActionFeedback from "./ActionFeedback.vue";
interface Category {
  id: number;
  name: string;
  host_count: number;
}
const props = defineProps<{ hostId?: number }>(),
  auth = useAuthStore(),
  categories = ref<Category[]>([]),
  selected = ref(0),
  name = ref(""),
  editing = ref(0),
  loading = ref(false),
  busy = ref(false),
  error = ref(""),
  success = ref("");
let version = 0;
async function load() {
  const current = ++version;
  loading.value = true;
  categories.value = [];
  error.value = "";
  try {
    const result = await request<{
      categories: Category[];
      current_category: number | null;
    }>("/host/categories", {
      query: props.hostId ? { host_id: props.hostId } : {},
    });
    if (current !== version) return;
    categories.value = result.data.categories;
    selected.value = result.data.current_category ?? 0;
  } catch (failure) {
    if (current === version) error.value = errorMessage(failure);
  } finally {
    if (current === version) loading.value = false;
  }
}
async function save() {
  if (busy.value || !name.value.trim() || !auth.can("manageproducts")) return;
  busy.value = true;
  error.value = "";
  try {
    await request("/host/category", {
      method: "POST",
      body: { cate_id: editing.value, cate_name: name.value.trim() },
    });
    name.value = "";
    editing.value = 0;
    await load();
    success.value = "分类已保存";
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function remove(category: Category) {
  if (
    busy.value ||
    !auth.can("manageproducts") ||
    !(await confirmAction({title:"删除服务分类",message:`确认删除“${category.name}”？其中的服务将移到默认分类。`,detail:`分类：${category.name}。此操作只调整分类，不删除分类内的服务。`,confirmLabel:"删除分类",tone:"danger"}))
  )
    return;
  if(busy.value)return;
  busy.value = true;
  error.value = "";
  try {
    await request("/host/category", {
      method: "DELETE",
      body: { cate_id: category.id },
    });
    await load();
    success.value = "分类已删除";
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
async function transfer() {
  if (busy.value || !props.hostId || !auth.can("manageproducts")) return;
  busy.value = true;
  error.value = "";
  try {
    await request("/host/category/transfer", {
      method: "POST",
      body: { host_id: props.hostId, cate_id: selected.value },
    });
    success.value = "服务分类已更新";
    await load();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
watch(() => props.hostId, load, { immediate: true });
onBeforeUnmount(() => {
  version++;
});
</script>
<template>
  <section class="ui-card">
    <h2>个人产品分类</h2>
    <ActionFeedback :error="error" :success="success" />
    <p v-if="loading" role="status">正在加载分类…</p>
    <form
      class="ui-inline"
      v-if="hostId && auth.can('manageproducts')"
      @submit.prevent="transfer"
    >
      <label class="ui-field"
        >当前服务分类<select v-model.number="selected" class="ui-input">
          <option :value="0">默认分类</option>
          <option
            v-for="category in categories"
            :key="category.id"
            :value="category.id"
          >
            {{ category.name }}
          </option>
        </select></label
      ><button class="ui-button" :disabled="busy || loading">保存分类</button>
    </form>
    <div class="category-list">
      <div v-for="category in categories" :key="category.id">
        <span
          >{{ category.name }}
          <small class="ui-muted">({{ category.host_count }})</small></span
        >
        <div class="ui-actions" v-if="auth.can('manageproducts')">
          <button
            class="ui-button ui-button--ghost"
            :disabled="busy"
            @click="
              editing = category.id;
              name = category.name;
            "
          >
            重命名</button
          ><button
            class="ui-button ui-button--ghost"
            :disabled="busy"
            @click="remove(category)"
          >
            删除
          </button>
        </div>
      </div>
      <p v-if="!categories.length && !loading" class="ui-muted">暂无个人分类</p>
    </div>
    <form
      class="ui-inline"
      v-if="auth.can('manageproducts')"
      @submit.prevent="save"
    >
      <input
        v-model="name"
        class="ui-input"
        maxlength="255"
        aria-label="分类名称"
        :placeholder="editing ? '新的分类名称' : '添加个人分类'"
        required
      /><button class="ui-button" :disabled="busy || !name.trim()">
        {{ editing ? "保存" : "添加" }}</button
      ><button
        v-if="editing"
        class="ui-button ui-button--ghost"
        type="button"
        @click="
          editing = 0;
          name = '';
        "
      >
        取消
      </button>
    </form>
  </section>
</template>
<style scoped>
.category-list {
  margin: var(--space-4) 0;
}
.category-list > div {
  display: flex;
  align-items: center;
  justify-content: space-between;
  border-bottom: 1px solid var(--color-border);
  padding: 0.6rem 0;
  font-size: 0.85rem;
}
.category-list .ui-actions {
  gap: 0.3rem;
}
form .ui-field {
  margin: 0;
  flex: 1;
}
form {
  flex-wrap: wrap;
}
</style>
