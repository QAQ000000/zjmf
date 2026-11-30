<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, ref } from "vue";
import { useRoute } from "vue-router";
import { Check, Send } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { downloadFile, errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import AttachmentPicker from "@/components/AttachmentPicker.vue";
import RichText from "@/components/RichText.vue";
import { date, safeUrl } from "@/utils/format";
interface Attachment {
  name?: string;
  url?: string;
  path?: string;
  filename?: string;
}
interface TicketPost {
  id?: number;
  content: string;
  name?: string;
  author?: string;
  user_type?: string;
  admin?: string;
  admin_id?: number;
  star?: number;
  create_time: number;
  attachments?: (string | Attachment)[];
}
interface TicketData {
  ticket: TicketPost & {
    id: number;
    tid: string;
    title: string;
    status: string;
    status_label?: string;
    department_name: string;
    priority: string;
    host?: string;
    closed?: boolean;
    status_id?: number;
  };
  replies: TicketPost[];
  evaluate: boolean;
}
const route = useRoute();
const endpoint = computed(() => `/tickets/${route.params.id}`);
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<TicketData>(endpoint);
const content = ref("");
const attachment = ref<string[]>([]);
const busy = ref(false);
const error = ref("");
const success = ref("");
const evaluation = ref<Record<number, number>>({});
function attachmentUrl(item: string | Attachment) {
  return safeUrl(typeof item === "string" ? item : item.url || item.path);
}
async function downloadAttachment(item: string | Attachment) {
  const url = attachmentUrl(item);
  if (!url.startsWith("/v1/client/tickets/")) {
    error.value = "无效的附件下载地址";
    return;
  }
  try {
    await downloadFile(url.slice("/v1/client".length), attachmentName(item));
  } catch (failure) {
    error.value = errorMessage(failure);
  }
}
function attachmentName(item: string | Attachment) {
  return typeof item === "string"
    ? item.split("/").pop() || "附件"
    : item.name || "附件";
}
async function action(name: "reply" | "close" | "evaluate", replyId = 0) {
  const target=endpoint.value;
  if (busy.value) return;
  if (name === "close" && !(await confirmAction({title:"关闭工单",message:"确认关闭此工单？",detail:`工单 #${data.value?.ticket.tid ?? route.params.id}。关闭后此问题将标记为已处理，请确认无需继续跟进。`,confirmLabel:"关闭工单",tone:"warning"}))) return;
  if(target!==endpoint.value||busy.value)return;
  busy.value = true;
  error.value = "";
  success.value = "";
  try {
    await request(`${target}/${name}`, {
      method: "POST",
      body:
        name === "reply"
          ? { content: content.value, attachment: attachment.value }
          : name === "evaluate"
            ? {
                star: Number(evaluation.value[replyId] ?? 5),
                rid: replyId,
                type: "r",
              }
            : {},
    });
    success.value =
      name === "reply"
        ? "回复已提交"
        : name === "close"
          ? "工单已关闭"
          : "评价已提交";
    if (name === "reply") {
      content.value = "";
      attachment.value = [];
    }
    await reload();
  } catch (failure) {
    error.value = errorMessage(failure);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>工单详情</h1>
        <p>工单记录与支持团队回复</p>
      </div>
      <RouterLink to="/tickets" class="ui-button">返回工单列表</RouterLink>
    </header>
    <FormFeedback :message="error" /><FormFeedback
      :message="success"
      tone="success"
    />
    <PageState :loading="loading" :error="loadError" @retry="reload"
      ><template v-if="data"
        ><section class="ui-card">
          <div class="ui-between">
            <h2>#{{ data.ticket.tid }} {{ data.ticket.title }}</h2>
            <span class="ui-badge">{{
              data.ticket.status_label || data.ticket.status
            }}</span>
          </div>
          <p class="ui-description">
            {{ data.ticket.department_name }} ·
            {{ date(data.ticket.create_time) }}
          </p>
          <div class="ui-divider" />
          <RichText :html="data.ticket.content" />
          <div class="ui-actions">
            <a
              v-for="(file, index) in data.ticket.attachments"
              :key="index"
              :href="attachmentUrl(file)"
              @click.prevent="downloadAttachment(file)"
              >{{ attachmentName(file) }}</a
            >
          </div>
        </section>
        <section
          v-for="(reply, index) in data.replies"
          :key="reply.id || index"
          :class="[
            'ui-card',
            { 'ticket-reply-admin': reply.user_type === 'admin' },
          ]"
          class="ticket-reply"
        >
          <div class="ui-between">
            <h2>
              {{
                reply.author ||
                reply.admin ||
                reply.name ||
                (reply.user_type === "admin" ? "支持团队" : "我的回复")
              }}
            </h2>
            <time class="ui-muted">{{ date(reply.create_time) }}</time>
          </div>
          <div class="ui-divider" />
          <RichText :html="reply.content" />
          <div class="ui-actions">
            <a
              v-for="(file, fileIndex) in reply.attachments"
              :key="fileIndex"
              :href="attachmentUrl(file)"
              @click.prevent="downloadAttachment(file)"
              >{{ attachmentName(file) }}</a
            >
          </div>
          <form
            v-if="
              data.evaluate &&
              reply.user_type === 'admin' &&
              reply.id &&
              !reply.star
            "
            class="ui-row ticket-evaluation"
            @submit.prevent="action('evaluate', reply.id)"
          >
            <label :for="`evaluate-${reply.id}`">评价此回复</label
            ><select
              :id="`evaluate-${reply.id}`"
              v-model="evaluation[reply.id]"
              class="ui-select ticket-evaluate"
            >
              <option :value="5">非常满意</option>
              <option :value="4">满意</option>
              <option :value="3">一般</option>
              <option :value="2">不满意</option>
              <option :value="1">非常不满意</option></select
            ><button
              class="ui-button ui-button-small"
              :disabled="busy"
              type="submit"
            >
              提交评价
            </button>
          </form>
        </section>
        <section class="ui-card">
          <h2>回复工单</h2>
          <form class="ui-form" @submit.prevent="action('reply')">
            <div class="ui-field">
              <label for="reply-content" class="sr-only">回复内容</label
              ><textarea
                id="reply-content"
                v-model="content"
                class="ui-textarea"
                required
                maxlength="10000"
                placeholder="请输入回复内容"
              />
            </div>
            <AttachmentPicker v-model="attachment" />
            <div class="ui-actions">
              <button
                class="ui-button ui-button-primary"
                :disabled="busy"
                type="submit"
              >
                <Send :size="16" aria-hidden="true" />提交回复</button
              ><button
                class="ui-button"
                :disabled="
                  busy || data.ticket.closed || Number(data.ticket.status) === 4
                "
                type="button"
                @click="action('close')"
              >
                <Check :size="16" aria-hidden="true" />关闭工单
              </button>
            </div>
          </form>
        </section>
      </template></PageState
    >
  </div>
</template>
<style scoped>
.ticket-reply-admin {
  border-left: 3px solid var(--color-brand);
}
.ticket-reply .ui-richtext {
  margin-top: var(--space-3);
}
.ticket-evaluate {
  width: 150px;
}
.ticket-evaluation {
  margin-top: var(--space-4);
}
</style>
