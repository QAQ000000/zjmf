<script setup lang="ts">
import { computed, ref } from "vue";
import { Plus, MessageSquare } from "@lucide/vue";
import { useResource } from "@/composables/useResource";
import PageState from "@/components/PageState.vue";
import Pagination from "@/components/Pagination.vue";
import { date } from "@/utils/format";
interface TicketRow {
  id: number;
  tid?: string;
  title: string;
  status: string;
  status_label?: string;
  department_name: string;
  product_name?: string;
  last_reply_time: number;
  create_time: number;
}
const page = ref(1);
const limit = 20;
const query = computed(() => ({ page: page.value, limit }));
const { data, loading, error, reload } = useResource<{
  list: TicketRow[];
  total: number;
}>(ref("/tickets"), query);
</script>
<template>
  <div class="ui-page">
    <header class="ui-page-title">
      <div>
        <h1>支持工单</h1>
        <p>查看处理进度，与支持团队沟通</p>
      </div>
      <RouterLink to="/tickets/new" class="ui-button ui-button-primary"
        ><Plus :size="17" aria-hidden="true" />提交工单</RouterLink
      >
    </header>
    <section class="ui-card">
      <PageState
        :loading="loading"
        :error="error"
        :empty="!data?.list.length"
        empty-text="您暂时没有工单"
        @retry="reload"
        ><div class="ui-table-wrap">
          <table class="ui-table">
            <thead>
              <tr>
                <th>工单编号</th>
                <th>主题</th>
                <th>部门</th>
                <th>关联产品</th>
                <th>状态</th>
                <th>最后回复</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="ticket in data?.list" :key="ticket.id">
                <td>#{{ ticket.tid || ticket.id }}</td>
                <td>
                  <RouterLink :to="`/tickets/${ticket.id}`" class="ui-inline"
                    ><MessageSquare :size="15" aria-hidden="true" />{{
                      ticket.title
                    }}</RouterLink
                  >
                </td>
                <td>{{ ticket.department_name }}</td>
                <td>{{ ticket.product_name || "—" }}</td>
                <td>
                  <span class="ui-badge">{{
                    ticket.status_label || ticket.status
                  }}</span>
                </td>
                <td>
                  {{ date(ticket.last_reply_time || ticket.create_time) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <Pagination
          v-model:page="page"
          :limit="limit"
          :total="Number(data?.total || 0)"
      /></PageState>
    </section>
  </div>
</template>
