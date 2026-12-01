<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { useRoute } from "vue-router";
import { ArrowLeft, RefreshCw } from "@lucide/vue";
import { request, errorMessage } from "@/api/http";
import { LatestRequest } from "@/modules/commerce/safety";
import {
  chartGeometry,
  dedicatedChart,
  localDateTime,
  normalizeSeries,
} from "@/modules/services/charts";
import type { ChartData } from "@/modules/services/charts";
import PageState from "@/components/PageState.vue";
interface Definition {
  type: string;
  title: string;
  select?: { value: string; name: string }[];
  switch_id?: number | string;
  port_name?: string;
}
const props = withDefaults(
  defineProps<{
    embedded?: boolean;
    capabilities?: { function: string; select?: Definition[] }[];
  }>(),
  { embedded: false },
);
const route = useRoute(),
  id = computed(() => String(route.params.id)),
  definitions = ref<Definition[]>([]),
  type = ref(""),
  selection = ref(""),
  start = ref(localDateTime(Date.now() - 604800000)),
  end = ref(localDateTime(Date.now())),
  loading = ref(false),
  fetching = ref(false),
  error = ref(""),
  chart = ref<ChartData | null>(null);
let lifecycle = 0;
const latest = new LatestRequest(),
  definition = computed(() =>
    definitions.value.find((item) => item.type === type.value),
  ),
  series = computed(() => normalizeSeries(chart.value ?? {})),
  geometry = computed(() => chartGeometry(series.value)),
  hasPoints = computed(() =>
    series.value.some((line) => line.points.length > 0),
  );
const tones = [
  "var(--color-brand)",
  "var(--color-success)",
  "var(--color-warning)",
  "var(--color-danger)",
];
const ticks = computed(() =>
  Array.from(
    { length: 5 },
    (_, i) =>
      geometry.value.minimum +
      ((geometry.value.maximum - geometry.value.minimum) * i) / 4,
  ),
);
function points(index: number) {
  const line = series.value[index];
  if (!line) return "";
  return line.points
    .map(
      (point, i) =>
        `${geometry.value.x(i, line.points.length)},${geometry.value.y(point.value)}`,
    )
    .join(" ");
}
async function load() {
  const version = ++lifecycle,
    hostId = id.value;
  loading.value = true;
  fetching.value = false;
  error.value = "";
  latest.invalidate();
  chart.value = null;
  definitions.value = [];
  try {
    const capabilities =
      props.capabilities ??
      (
        await request<{ function: string; select?: Definition[] }[]>(
          `/hosts/${hostId}/module`,
        )
      ).data;
    if (version !== lifecycle) return;
    const capability = capabilities.find(
      (row) => row.function === "module_chart",
    );
    definitions.value = (capability?.select ?? []).filter(
      (row) => typeof row.type === "string" && row.type.length > 0,
    );
    if (capability && !definitions.value.length) {
      const ports = await request<{
        ports: { switch_id: number | string; name: string }[];
      }>(`/hosts/${hostId}/module/traffic/ports`);
      if (version !== lifecycle) return;
      definitions.value = ports.data.ports.map((port, index) => ({
        type: `dedicated-${index}`,
        title: `流量 · ${port.name}`,
        switch_id: port.switch_id,
        port_name: port.name,
      }));
    }
    type.value = definitions.value[0]?.type ?? "";
    selection.value = definition.value?.select?.[0]?.value ?? "";
    if (type.value) await refresh();
  } catch (failure) {
    if (version === lifecycle) error.value = errorMessage(failure);
  } finally {
    if (version === lifecycle) loading.value = false;
  }
}
async function refresh() {
  if (!type.value || fetching.value) return;
  const version = lifecycle,
    hostId = id.value;
  const first = new Date(start.value).getTime(),
    last = new Date(end.value).getTime();
  if (!Number.isFinite(first) || !Number.isFinite(last) || first > last) {
    error.value = "请选择有效的起止时间";
    return;
  }
  fetching.value = true;
  error.value = "";
  chart.value = null;
  const selected = definition.value;
  try {
    await latest.run(
      async (signal) => {
        if (selected?.switch_id !== undefined) {
          const result = await request<{
            unit?: string;
            traffic?: {
              type?: string;
              time?: string | number;
              value?: unknown;
            }[];
          }>(`/hosts/${hostId}/module/traffic`, {
            query: {
              switch_id: selected.switch_id,
              port_name: selected.port_name,
              start_time: first,
              end_time: last,
            },
            signal,
          });
          return dedicatedChart(result.data);
        }
        return (
          await request<ChartData>(`/hosts/${hostId}/module/charts`, {
            query: {
              type: type.value,
              select: selection.value,
              start: first,
              end: last,
            },
            signal,
          })
        ).data;
      },
      (result) => {
        chart.value = result;
      },
    );
  } catch (failure) {
    if (version === lifecycle) error.value = errorMessage(failure);
  } finally {
    if (version === lifecycle) fetching.value = false;
  }
}
function changeType() {
  selection.value = definition.value?.select?.[0]?.value ?? "";
  void refresh();
}
watch([id, () => props.capabilities], load, { immediate: true });
onBeforeUnmount(() => {
  lifecycle++;
  latest.invalidate();
});
</script>
<template>
  <header v-if="!embedded" class="ui-page-heading">
    <div>
      <RouterLink class="ui-muted" :to="`/services/${id}`"
        ><ArrowLeft :size="14" /> 服务详情</RouterLink
      >
      <h1 class="ui-page-title">运行图表</h1>
      <p class="ui-muted">
        读取服务模块提供的监测数据，不在前端推算资源使用量。
      </p>
    </div>
  </header>
  <PageState :loading="loading" :error="error" @retry="load"
    ><section class="ui-card">
      <p v-if="!definitions.length" class="ui-state">
        此服务模块当前没有提供可用图表。
      </p>
      <template v-else
        ><form class="chart-filters" @submit.prevent="refresh">
          <label class="ui-field"
            >监测项目<select
              v-model="type"
              class="ui-input"
              :disabled="fetching"
              @change="changeType"
            >
              <option
                v-for="item in definitions"
                :key="item.type"
                :value="item.type"
              >
                {{ item.title }}
              </option>
            </select></label
          ><label v-if="definition?.select?.length" class="ui-field"
            >设备<select
              v-model="selection"
              class="ui-input"
              :disabled="fetching"
            >
              <option
                v-for="item in definition.select"
                :key="item.value"
                :value="item.value"
              >
                {{ item.name }}
              </option>
            </select></label
          ><label class="ui-field"
            >开始时间<input
              v-model="start"
              type="datetime-local"
              class="ui-input"
              required
              :disabled="fetching" /></label
          ><label class="ui-field"
            >结束时间<input
              v-model="end"
              type="datetime-local"
              class="ui-input"
              required
              :disabled="fetching" /></label
          ><button class="ui-button" :disabled="fetching">
            <RefreshCw :size="14" />{{ fetching ? "加载中…" : "更新图表" }}
          </button>
        </form>
        <p v-if="fetching" role="status">正在读取监测数据…</p>
        <template v-else-if="chart"
          ><div class="chart-heading">
            <h2>{{ definition?.title }}</h2>
            <span class="ui-muted">{{ chart.unit }}</span>
          </div>
          <div class="native-chart" v-if="hasPoints">
            <svg
              :viewBox="`0 0 ${geometry.width} ${geometry.height}`"
              role="img"
              :aria-label="`${definition?.title}，单位 ${chart.unit ?? ''}`"
            >
              <g v-for="tick in ticks" :key="tick" class="chart-grid">
                <line
                  :x1="geometry.left"
                  :x2="geometry.width - geometry.right"
                  :y1="geometry.y(tick)"
                  :y2="geometry.y(tick)"
                />
                <text
                  :x="geometry.left - 8"
                  :y="geometry.y(tick) + 4"
                  text-anchor="end"
                >
                  {{ tick.toFixed(1) }}
                </text>
              </g>
              <g
                v-for="(line, index) in series"
                :key="line.name"
                :style="{ color: tones[index % tones.length] }"
              >
                <template v-if="chart.chart_type === 'bar'">
                  <rect
                    v-for="(point, i) in line.points"
                    :key="i"
                    :x="geometry.x(i, line.points.length) - 4 + index * 8"
                    :y="Math.min(geometry.y(0), geometry.y(point.value))"
                    width="7"
                    :height="
                      Math.max(
                        1,
                        Math.abs(geometry.y(0) - geometry.y(point.value)),
                      )
                    "
                    fill="currentColor"
                  >
                    <title>
                      {{ line.name }}: {{ point.value }} {{ chart.unit }}，{{
                        point.time
                      }}
                    </title>
                  </rect>
                </template>
                <template v-else>
                  <polygon
                    v-if="chart.chart_type === 'area' && line.points.length"
                    :points="`${geometry.x(0, line.points.length)},${geometry.y(0)} ${points(index)} ${geometry.x(line.points.length - 1, line.points.length)},${geometry.y(0)}`"
                    fill="currentColor"
                    opacity=".12"
                  />
                  <polyline
                    :points="points(index)"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    vector-effect="non-scaling-stroke"
                  />
                  <circle
                    v-for="(point, i) in line.points"
                    :key="i"
                    :cx="geometry.x(i, line.points.length)"
                    :cy="geometry.y(point.value)"
                    r="2"
                    fill="currentColor"
                  >
                    <title>
                      {{ line.name }}: {{ point.value }} {{ chart.unit }}，{{
                        point.time
                      }}
                    </title>
                  </circle>
                </template>
              </g>
              <text
                :x="geometry.left"
                :y="geometry.height - 8"
                class="chart-axis-time"
              >
                {{ series[0]?.points[0]?.time }}
              </text>
              <text
                :x="geometry.width - geometry.right"
                :y="geometry.height - 8"
                text-anchor="end"
                class="chart-axis-time"
              >
                {{ series[0]?.points.at(-1)?.time }}
              </text>
            </svg>
          </div>
          <p v-else class="ui-state">所选时间范围暂无监测数据。</p>
          <div class="chart-legend">
            <span
              v-for="(line, index) in series"
              :key="line.name"
              :style="{ color: tones[index % tones.length] }"
              ><i />{{ line.name }}</span
            >
          </div>
          <details v-if="hasPoints">
            <summary>查看数据明细</summary>
            <div v-for="line in series" :key="line.name" class="chart-data">
              <h3>{{ line.name }}</h3>
              <div class="ui-table-wrap">
                <table class="ui-table">
                  <thead>
                    <tr>
                      <th>时间</th>
                      <th>数值 ({{ chart.unit }})</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="(point, index) in line.points" :key="index">
                      <td>{{ point.time }}</td>
                      <td>{{ point.value }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </details></template
        ></template
      >
    </section></PageState
  >
</template>
<style scoped>
.chart-filters {
  display: flex;
  gap: var(--space-4);
  flex-wrap: wrap;
  align-items: end;
}
.chart-filters .ui-field {
  margin: 0;
  flex: 1;
  min-width: 10rem;
}
.chart-heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: var(--space-6);
}
.native-chart {
  width: 100%;
  overflow-x: auto;
}
.native-chart svg {
  min-width: 500px;
  width: 100%;
  display: block;
}
.chart-grid line {
  stroke: var(--color-border);
  stroke-dasharray: 4 4;
}
.chart-grid text,
.chart-axis-time {
  fill: var(--color-text-muted);
  font-size: 10px;
}
.chart-legend {
  display: flex;
  gap: 1.5rem;
  justify-content: center;
  flex-wrap: wrap;
  margin-bottom: var(--space-6);
  font-size: 0.8rem;
}
.chart-legend i {
  width: 0.7rem;
  height: 0.7rem;
  border-radius: 50%;
  background: currentColor;
  display: inline-block;
  margin-inline-end: 0.4rem;
}
.chart-data {
  max-height: 24rem;
  overflow: auto;
}
summary {
  cursor: pointer;
  color: var(--color-text-secondary);
}
</style>
