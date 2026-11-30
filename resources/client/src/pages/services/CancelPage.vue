<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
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
  const hostId=id.value,chosenType=type.value,chosenReason=reason.value;
  if (
    pending.value ||
    !(await confirmAction({title:remove ? "撤销取消申请" : "申请取消服务",message:remove
        ? "确认撤销取消申请？"
        : "取消服务可能导致数据丢失，请确认已备份。是否继续？",detail:`服务 #${id.value}。${remove ? "撤销后将取消当前停用计划。" : type.value === "Immediate" ? "服务将立即删除，此操作不可逆，全部数据可能丢失。" : "服务将在当前计费周期结束时删除，届时全部数据可能丢失。"}`,confirmLabel:remove ? "撤销申请" : "确认取消服务",tone:remove ? "primary" : "danger"}))
  )
    return;
  if(hostId!==id.value||pending.value)return;
  pending.value = true;
  failure.value = "";
  try {
    await request(`/hosts/${hostId}/cancel`, {
      method: remove ? "DELETE" : "POST",
      body: remove ? undefined : { type: chosenType, reason: chosenReason },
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
