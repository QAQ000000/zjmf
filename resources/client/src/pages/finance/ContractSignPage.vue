<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { computed, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { useResource } from "@/composables/useResource";
import { request, errorMessage } from "@/api/http";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
import RichText from "@/components/RichText.vue";
const route = useRoute(),
  router = useRouter(),
  id = computed(() => String(route.params.id)),
  canvas = ref<HTMLCanvasElement | null>(null),
  drawn = ref(false),
  drawing = ref(false),
  accepted = ref(false),
  busy = ref(false),
  failure = ref("");
interface Contract {
  contract: { name: string; content_html: string };
  party: { username: string; institutions: string; addr: string };
  party_b: { username: string; institutions: string };
}
const { data, loading, error, reload } = useResource<Contract>(
  computed(() => `/contracts/${id.value}`),
);
function point(event: PointerEvent) {
  const node = canvas.value!,
    rect = node.getBoundingClientRect();
  return [
    ((event.clientX - rect.left) * node.width) / rect.width,
    ((event.clientY - rect.top) * node.height) / rect.height,
  ] as const;
}
function start(event: PointerEvent) {
  if (!canvas.value) return;
  drawing.value = true;
  drawn.value = true;
  canvas.value.setPointerCapture?.(event.pointerId);
  const ctx = canvas.value.getContext("2d")!;
  ctx.beginPath();
  ctx.moveTo(...point(event));
  ctx.strokeStyle = getComputedStyle(document.documentElement)
    .getPropertyValue("--color-text-strong")
    .trim();
  ctx.lineWidth = 3;
  ctx.lineCap = "round";
}
function move(event: PointerEvent) {
  if (!drawing.value || !canvas.value) return;
  const ctx = canvas.value.getContext("2d")!;
  ctx.lineTo(...point(event));
  ctx.stroke();
}
function clear() {
  canvas.value?.getContext("2d")?.clearRect(0, 0, 800, 200);
  drawn.value = false;
}
async function sign() {
  const contractId=id.value;
  if (
    !canvas.value ||
    !drawn.value ||
    !accepted.value ||
    busy.value ||
    !(await confirmAction({title:"签署电子合同",message:"确认签署此合同？",detail:`合同：${data.value?.contract.name || `#${id.value}`}。确认即提交当前手写签名并表示同意合同全部条款。`,confirmLabel:"确认签署",tone:"warning"}))
  )
    return;
  if(contractId!==id.value||busy.value||!drawn.value||!accepted.value)return;
  busy.value = true;
  failure.value = "";
  try {
    const sign = canvas.value.toDataURL("image/png");
    await request(`/contracts/${contractId}/sign`, {
      method: "POST",
      body: { sign, type: "F" },
    });
    await router.push("/contracts");
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <h1 class="ui-page-title">{{ data?.contract.name || "签署电子合同" }}</h1>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><section class="ui-card contract-document">
      <div class="ui-description">
        <p>甲方：{{ data?.party.institutions || data?.party.username }}</p>
        <p>乙方：{{ data?.party_b.institutions || data?.party_b.username }}</p>
      </div>
      <RichText :html="data?.contract.content_html" />
    </section>
    <section class="ui-card">
      <h2>手写签名</h2>
      <p class="ui-muted">请使用鼠标或手指在下方签名。</p>
      <canvas
        ref="canvas"
        width="800"
        height="200"
        class="signature-pad"
        aria-label="手写签名区"
        @pointerdown="start"
        @pointermove="move"
        @pointerup="drawing = false"
        @pointercancel="drawing = false"
      /><button class="ui-button" @click="clear">重新签名</button>
      <form class="ui-stack" @submit.prevent="sign">
        <label class="ui-checkbox"
          ><input
            type="checkbox"
            v-model="accepted"
            required
          />我已阅读并同意本合同全部内容。</label
        ><ActionFeedback :error="failure" /><button
          class="ui-button ui-button--primary"
          :disabled="busy || !drawn || !accepted"
        >
          确认签署
        </button>
      </form>
    </section></PageState
  >
</template>
<style scoped>
.contract-document {
  margin-bottom: var(--space-6);
}
.signature-pad {
  display: block;
  width: 100%;
  height: 200px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-control);
  background: var(--color-surface);
  touch-action: none;
  margin: var(--space-4) 0;
}
.ui-stack {
  margin-top: var(--space-4);
}
</style>
