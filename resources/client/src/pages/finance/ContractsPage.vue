<script setup lang="ts">
import { confirmAction } from "@/composables/useOverlay";
import { ref, computed } from "vue";
import { useRouter } from "vue-router";
import { useResource } from "@/composables/useResource";
import { request, errorMessage } from "@/api/http";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import ActionFeedback from "@/components/ActionFeedback.vue";
interface Contract {
  id: number;
  pdf_num: string;
  name: string;
  domain: string;
  status: number;
  status_zh: string;
  invoice_id?: number;
}
const router = useRouter(),
  page = ref(1),
  tab = ref("list"),
  host = ref(""),
  failure = ref(""),
  busy = ref(false);
const { data, loading, error, reload } = useResource<{
  lists: Contract[];
  total: number;
  bases: { id: number; name: string }[];
}>(
  ref("/contracts"),
  computed(() => ({ page: page.value, limit: 20 })),
);
const eligible = ref<{ id: number; name: string; domain?: string }[]>([]);
async function chooseHosts() {
  tab.value = "hosts";
  try {
    const r = await request<{
      list?: typeof eligible.value;
      hosts?: typeof eligible.value;
      lists?: typeof eligible.value;
    }>("/contracts/hosts", {
      query: {
        page: 1,
        limit: 100,
        start_time: 0,
        end_time: 0,
        keywords: "",
        type: "",
      },
    });
    eligible.value = r.data.list ?? r.data.hosts ?? r.data.lists ?? [];
  } catch (e) {
    failure.value = errorMessage(e);
  }
}
async function create(tplid?: number) {
  if (busy.value) return;
  busy.value = true;
  failure.value = "";
  try {
    const r = await request<{ id: number }>("/contracts", {
      method: "POST",
      body: { tplid: tplid ?? 0, hid: tplid ? 0 : Number(host.value) },
    });
    await router.push(`/contracts/${r.data.id}`);
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
async function remove(row: Contract, action: "cancel" | "delete") {
  if (!(await confirmAction({title:action === "cancel" ? "作废合同" : "删除合同",message:`确认${action === "cancel" ? "作废" : "删除"}此合同？`,detail:`合同：${row.name || row.pdf_num || `#${row.id}`}。${action === "cancel" ? "作废后该合同将不再作为有效合同使用。" : "删除后该记录将从合同列表移除。"}`,confirmLabel:action === "cancel" ? "作废合同" : "删除合同",tone:"danger"}))) return;
  if(busy.value)return;
  busy.value = true;
  failure.value = "";
  try {
    await request(
      `/contracts/${row.id}${action === "cancel" ? "/cancel" : ""}`,
      { method: action === "cancel" ? "POST" : "DELETE" },
    );
    await reload();
  } catch (e) {
    failure.value = errorMessage(e);
  } finally {
    busy.value = false;
  }
}
async function download(id: number) {
  try {
    const r = await request<{ pdf_address: string }>(
      `/contracts/${id}/download`,
    );
    const url = r.data.pdf_address;
    if (typeof url === "string" && url.startsWith("/") && !url.startsWith("//"))
      window.open(url, "_blank", "noopener");
  } catch (e) {
    failure.value = errorMessage(e);
  }
}
</script>
<template>
  <header class="ui-page-heading">
    <h1 class="ui-page-title">电子合同</h1>
    <button class="ui-button ui-button--primary" @click="chooseHosts">
      申请产品合同
    </button>
  </header>
  <ActionFeedback :error="failure" />
  <section class="ui-card" v-if="tab === 'hosts'">
    <h2>选择产品</h2>
    <form @submit.prevent="create()">
      <label class="ui-field"
        >可申请产品<select v-model="host" required class="ui-input">
          <option value="">请选择</option>
          <option v-for="h in eligible" :key="h.id" :value="h.id">
            #{{ h.id }} {{ h.name }} {{ h.domain }}
          </option>
        </select></label
      ><button class="ui-button ui-button--primary" :disabled="busy || !host">
        生成合同</button
      ><button type="button" class="ui-button" @click="tab = 'list'">
        返回
      </button>
    </form>
  </section>
  <PageState :loading="loading" :error="error" @retry="reload"
    ><section class="ui-card" v-if="data?.bases?.length">
      <h2>待签基础合同</h2>
      <button
        v-for="base in data.bases"
        :key="base.id"
        class="ui-button"
        :disabled="busy"
        @click="create(base.id)"
      >
        {{ base.name }} · 签署
      </button>
    </section>
    <section class="ui-card">
      <div class="ui-table-wrap">
        <table class="ui-table">
          <thead>
            <tr>
              <th>合同编号</th>
              <th>产品</th>
              <th>状态</th>
              <th>操作</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in data?.lists" :key="row.id">
              <td>{{ row.pdf_num }}</td>
              <td>{{ row.name }} {{ row.domain }}</td>
              <td>{{ row.status_zh }}</td>
              <td>
                <RouterLink
                  v-if="Number(row.status) === 2"
                  :to="`/contracts/${row.id}`"
                  >签署</RouterLink
                ><button v-else class="ui-button" @click="download(row.id)">
                  下载</button
                ><RouterLink
                  v-if="row.invoice_id"
                  :to="`/payment/${row.invoice_id}`"
                  >支付邮寄费用</RouterLink
                ><button
                  class="ui-button"
                  v-if="Number(row.status) === 2"
                  :disabled="busy"
                  @click="remove(row, 'delete')"
                >
                  删除
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p v-if="!data?.lists?.length" class="ui-state">暂无合同</p>
      <Pagination
        v-model:page="page"
        :limit="20"
        :total="data?.total ?? 0"
      /></section
  ></PageState>
</template>
