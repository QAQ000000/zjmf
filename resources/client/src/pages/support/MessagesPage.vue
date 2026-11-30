<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, ref, watch } from "vue";
import { Bell, CheckCheck, Trash2 } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { useAuthStore } from "@/stores/auth";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import RichText from "@/components/RichText.vue";
import { date } from "@/utils/format";
interface Message {
  id: number;
  title: string;
  content: string;
  type: number;
  create_time: number;
  read_time: number;
}
const auth = useAuthStore();
const type = ref(0);
const page = ref(1);
const limit = 20;
const query = computed(() => ({ type: type.value, page: page.value, limit }));
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<{ list: Message[]; total: number }>(ref("/messages"), query);
const opened = ref<number[]>([]);
const pending = ref(0);
const error = ref("");
watch(type, () => {
  page.value = 1;
});
const types = [
  { id: 0, label: "全部消息" },
  { id: 1, label: "工单消息" },
  { id: 2, label: "产品消息" },
  { id: 3, label: "站内消息" },
  { id: 4, label: "活动消息" },
];
async function update(message: Message, action: "read" | "delete") {
  if (pending.value) return;
  if (action === "delete" && !(await confirmAction({title:"删除站内消息",message:"确认删除这条消息？",detail:`消息：${message.title || `#${message.id}`}。删除后将不再显示在消息列表。`,confirmLabel:"删除消息",tone:"danger"}))) return;
  pending.value = message.id;
  error.value = "";
  try {
    await request(
      `/messages/${message.id}${action === "read" ? "/read" : ""}`,
      { method: action === "read" ? "PUT" : "DELETE" },
    );
    await reload();
    await auth.initialize(true);
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    pending.value = 0;
  }
}
function toggle(message: Message) {
  opened.value = opened.value.includes(message.id)
    ? opened.value.filter((id) => id !== message.id)
    : [...opened.value, message.id];
  if (!message.read_time && opened.value.includes(message.id))
    void update(message, "read");
}
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>站内消息</h1>
        <p>订单、服务与支持通知</p>
      </div>
    </header>
    <FormFeedback :message="error" />
    <section class="ui-card">
      <div class="ui-tabs" role="tablist" aria-label="消息类型">
        <button
          v-for="item in types"
          :key="item.id"
          class="ui-tab"
          type="button"
          role="tab"
          :aria-selected="type === item.id"
          @click="type = item.id"
        >
          {{ item.label }}
        </button>
      </div>
      <PageState
        :loading="loading"
        :error="loadError"
        :empty="!data?.list.length"
        @retry="reload"
        ><div class="message-list">
          <article
            v-for="message in data?.list"
            :key="message.id"
            class="message-item"
          >
            <div class="ui-between">
              <button
                class="message-title"
                type="button"
                :aria-expanded="opened.includes(message.id)"
                @click="toggle(message)"
              >
                <Bell :size="16" aria-hidden="true" /><strong>{{
                  message.title
                }}</strong
                ><span
                  v-if="!message.read_time"
                  class="ui-badge ui-badge-danger"
                  >未读</span
                >
              </button>
              <div class="ui-inline">
                <time class="ui-muted">{{ date(message.create_time) }}</time
                ><button
                  v-if="!message.read_time"
                  type="button"
                  class="ui-icon-button"
                  :disabled="Boolean(pending)"
                  aria-label="标记已读"
                  @click="update(message, 'read')"
                >
                  <CheckCheck :size="17" aria-hidden="true" /></button
                ><button
                  type="button"
                  class="ui-icon-button"
                  :disabled="Boolean(pending)"
                  aria-label="删除消息"
                  @click="update(message, 'delete')"
                >
                  <Trash2 :size="17" aria-hidden="true" />
                </button>
              </div>
            </div>
            <RichText
              v-if="opened.includes(message.id)"
              :html="message.content"
            />
          </article>
        </div>
        <Pagination
          v-model:page="page"
          :limit="limit"
          :total="Number(data?.total || 0)"
      /></PageState>
    </section>
  </div>
</template>
<style scoped>
.message-list {
  display: grid;
}
.message-item {
  padding: var(--space-5) 0;
  border-bottom: 1px solid var(--color-border);
}
.message-title {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  border: 0;
  background: none;
  color: var(--color-text);
  text-align: left;
  padding: 0;
}
.message-title strong {
  font-weight: var(--font-weight-medium);
}
.message-item .ui-richtext {
  margin-top: var(--space-4);
}
</style>
