<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { useRouter } from "vue-router";
import { Send } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import { errorMessage, request } from "@/api/http";
import PageState from "@/components/PageState.vue";
import FormFeedback from "@/components/FormFeedback.vue";
import AttachmentPicker from "@/components/AttachmentPicker.vue";
interface CustomField {
  id: number;
  name: string;
  type: string;
  options?: string | string[];
  required?: number;
  description?: string;
}
interface TicketOptions {
  host: { id: number; name: string; product_name: string; ip: string }[];
  priority: string[];
  department: { id: number; name: string; custom_fields: CustomField[] }[];
}
const router = useRouter();
const {
  data,
  loading,
  error: loadError,
  reload,
} = useResource<TicketOptions>(ref("/tickets/page"));
const department = ref(0);
const host = ref(0);
const priority = ref("medium");
const title = ref("");
const content = ref("");
const attachment = ref<string[]>([]);
const custom = reactive<Record<string, string>>({});
const busy = ref(false);
const error = ref("");
const fields = computed(
  () =>
    data.value?.department.find((item) => item.id === Number(department.value))
      ?.custom_fields ?? [],
);
watch(data, (value) => {
  department.value = Number(value?.department[0]?.id ?? 0);
});
const fieldOptions = (field: CustomField) =>
  Array.isArray(field.options)
    ? field.options
    : (field.options ?? "").split(",");
async function submit() {
  if (busy.value) return;
  busy.value = true;
  error.value = "";
  try {
    const result = await request<{ id: number }>("/tickets", {
      method: "POST",
      body: {
        department_id: Number(department.value),
        host_id: Number(host.value),
        priority: priority.value,
        title: title.value,
        content: content.value,
        attachment: attachment.value,
        custom_fields: Object.fromEntries(
          fields.value.map((field) => [
            field.id,
            custom[String(field.id)] ?? "",
          ]),
        ),
      },
    });
    await router.push(`/tickets/${result.data.id}`);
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
        <h1>提交工单</h1>
        <p>选择对应部门，并描述您遇到的问题</p>
      </div>
      <RouterLink to="/tickets" class="ui-button">返回工单列表</RouterLink>
    </header>
    <section class="ui-card">
      <PageState
        :loading="loading"
        :error="loadError"
        :empty="!data?.department.length"
        empty-text="当前没有可用的工单部门"
        @retry="reload"
        ><form class="ui-form" @submit.prevent="submit">
          <FormFeedback :message="error" />
          <div class="ui-form-grid">
            <div class="ui-field">
              <label for="ticket-department">服务部门</label
              ><select
                id="ticket-department"
                v-model="department"
                class="ui-select"
                required
              >
                <option
                  v-for="item in data?.department"
                  :key="item.id"
                  :value="item.id"
                >
                  {{ item.name }}
                </option>
              </select>
            </div>
            <div class="ui-field">
              <label for="ticket-priority">优先级</label
              ><select
                id="ticket-priority"
                v-model="priority"
                class="ui-select"
              >
                <option value="low">低</option>
                <option value="medium">中</option>
                <option value="high">高</option>
              </select>
            </div>
            <div class="ui-field ui-form-full">
              <label for="ticket-host">关联服务</label
              ><select id="ticket-host" v-model="host" class="ui-select">
                <option :value="0">不关联产品</option>
                <option
                  v-for="item in data?.host"
                  :key="item.id"
                  :value="item.id"
                >
                  {{ item.product_name }} - {{ item.name }} {{ item.ip }}
                </option>
              </select>
            </div>
          </div>
          <div v-for="field in fields" :key="field.id" class="ui-field">
            <label :for="`ticket-custom-${field.id}`"
              >{{ field.name
              }}<span v-if="Number(field.required) === 1"> *</span></label
            ><select
              v-if="field.type === 'dropdown'"
              :id="`ticket-custom-${field.id}`"
              v-model="custom[String(field.id)]"
              class="ui-select"
              :required="Number(field.required) === 1"
            >
              <option value="">请选择</option>
              <option
                v-for="value in fieldOptions(field)"
                :key="value"
                :value="value"
              >
                {{ value }}
              </option></select
            ><textarea
              v-else-if="field.type === 'textarea'"
              :id="`ticket-custom-${field.id}`"
              v-model="custom[String(field.id)]"
              class="ui-textarea"
              :required="Number(field.required) === 1"
            /><label v-else-if="field.type === 'tickbox'" class="ui-checkbox"
              ><input
                :id="`ticket-custom-${field.id}`"
                v-model="custom[String(field.id)]"
                type="checkbox"
                true-value="on"
                false-value=""
                :required="Number(field.required) === 1"
              />是</label
            ><input
              v-else
              :id="`ticket-custom-${field.id}`"
              v-model="custom[String(field.id)]"
              class="ui-input"
              :type="field.type === 'password' ? 'password' : 'text'"
              :required="Number(field.required) === 1"
            /><small>{{ field.description }}</small>
          </div>
          <div class="ui-field">
            <label for="ticket-title">工单主题</label
            ><input
              id="ticket-title"
              v-model="title"
              class="ui-input"
              required
              maxlength="255"
              placeholder="请概括您的问题"
            />
          </div>
          <div class="ui-field">
            <label for="ticket-content">问题描述</label
            ><textarea
              id="ticket-content"
              v-model="content"
              class="ui-textarea ticket-content"
              required
              maxlength="10000"
              placeholder="请提供问题现象、发生时间与相关信息，保留换行"
            />
          </div>
          <AttachmentPicker v-model="attachment" />
          <div class="ui-actions">
            <button
              class="ui-button ui-button-primary"
              :disabled="busy"
              type="submit"
            >
              <span v-if="busy" class="ui-spinner" /><Send
                v-else
                :size="17"
                aria-hidden="true"
              />{{ busy ? "正在提交…" : "提交工单" }}
            </button>
          </div>
        </form></PageState
      >
    </section>
  </div>
</template>
<style scoped>
.ticket-content {
  min-height: 230px;
}
</style>
