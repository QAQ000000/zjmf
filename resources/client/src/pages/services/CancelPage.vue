<script setup lang="ts">
import { computed, ref } from "vue";
import { useRoute } from "vue-router";
import { useResource } from "@/composables/useResource";
import { request, errorMessage } from "@/api/http";
import PageState from "@/components/PageState.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
const route = useRoute(),
  id = computed(() => String(route.params.id)),
  type = ref("Endofbilling"),
  reason = ref(""),
  pending = ref(false),
  failure = ref(""),
  success = ref("");
const { data, loading, error, reload } = useResource<{
  cancel: { type?: string; reason?: string };
}>(computed(() => `/hosts/${id.value}/cancel`));
async function submit(remove = false) {
  if (
    pending.value ||
    !window.confirm(
      remove
        ? "确认撤销取消申请？"
        : "取消服务可能导致数据丢失，请确认已备份。是否继续？",
    )
  )
    return;
  pending.value = true;
  failure.value = "";
  try {
    await request(`/hosts/${id.value}/cancel`, {
      method: remove ? "DELETE" : "POST",
      body: remove ? undefined : { type: type.value, reason: reason.value },
    });
    success.value = remove ? "已撤销申请" : "取消申请已提交";
    await reload();
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    pending.value = false;
  }
}
</script>
<template>
  <h1 class="ui-page-title">申请取消服务</h1>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><section class="ui-card">
      <p class="ui-notice ui-notice--danger">
        取消后可能永久删除产品和数据。请提前完成数据备份。
      </p>
      <ActionFeedback :error="failure" :success="success" />
      <div v-if="data?.cancel?.type">
        <p>已提交：{{ data.cancel.type }} — {{ data.cancel.reason }}</p>
        <button class="ui-button" :disabled="pending" @click="submit(true)">
          撤销申请
        </button>
      </div>
      <form v-else @submit.prevent="submit()">
        <label class="ui-field"
          >取消时间<select class="ui-input" v-model="type">
            <option value="Endofbilling">当前计费周期结束时</option>
            <option value="Immediate">立即取消</option>
          </select></label
        ><label class="ui-field"
          >取消原因<textarea
            v-model="reason"
            class="ui-input"
            required
            maxlength="2000"
            rows="5"
          /></label
        ><button
          class="ui-button ui-button--danger"
          :disabled="pending || !reason.trim()"
        >
          提交申请
        </button>
      </form>
    </section></PageState
  >
</template>
