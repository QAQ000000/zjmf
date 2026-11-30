<script setup lang="ts">
import { computed } from "vue";
import { Check, Monitor, Terminal } from "@lucide/vue";
import type { ConfigOption } from "@/api/commerce";
import { isQuantity } from "@/modules/commerce/safety";
import {
  optionFamilies,
  quantityError,
  quantityRanges,
  regionChoices,
} from "@/modules/commerce/presentation";
const props = defineProps<{
  option: ConfigOption;
  choices: { id: number; label: string }[];
  modelValue: string | number;
}>();
const emit = defineEmits<{ "update:modelValue": [value: string | number] }>();
const type = computed(() => Number(props.option.option_type));
const families = computed(() =>
  optionFamilies(props.option)
    .map((f) => ({
      ...f,
      children: f.children.filter((c) =>
        props.choices.some((v) => v.id === Number(c.id)),
      ),
    }))
    .filter((f) => f.children.length),
);
const family = computed(
  () =>
    families.value.find((f) =>
      f.children.some((c) => String(c.id) === String(props.modelValue)),
    ) ?? families.value[0],
);
const regions = computed(() =>
  regionChoices(props.option).filter((row) =>
    props.choices.some((c) => c.id === row.id),
  ),
);
const ranges = computed(() => quantityRanges(props.option));
const invalid = computed(() =>
  isQuantity(props.option) ? quantityError(props.option, props.modelValue) : "",
);
function input(event: Event) {
  emit("update:modelValue", (event.target as HTMLInputElement).value);
}
function changeFamily(event: Event) {
  const value = families.value.find(
    (f) => f.key === (event.target as HTMLSelectElement).value,
  )?.children[0]?.id;
  if (value !== undefined) emit("update:modelValue", Number(value));
}
</script>
<template>
  <div class="configuration-control">
    <div v-if="isQuantity(option)" class="quantity-control">
      <div class="quantity-entry">
        <input
          :id="`configuration-${option.id}`"
          :value="modelValue"
          class="ui-input"
          type="number"
          :min="
            Math.ceil(
              Number(option.qty_minimum ?? 0) /
                Math.max(1, Number(option.qty_stage) || 1),
            ) * Math.max(1, Number(option.qty_stage) || 1)
          "
          :max="option.qty_maximum"
          :step="Math.max(1, Number(option.qty_stage) || 1)"
          :aria-invalid="Boolean(invalid)"
          @input="input"
          required
        /><span>{{ option.unit }}</span>
      </div>
      <input
        :value="modelValue"
        :aria-label="`${option.option_name} 滑块`"
        type="range"
        :min="
          Math.ceil(
            Number(option.qty_minimum ?? 0) /
              Math.max(1, Number(option.qty_stage) || 1),
          ) * Math.max(1, Number(option.qty_stage) || 1)
        "
        :max="option.qty_maximum ?? 100"
        :step="Math.max(1, Number(option.qty_stage) || 1)"
        @input="input"
      />
      <small class="range-hint"
        >可选：{{ ranges.map((r) => `${r.min}–${r.max}`).join("、")
        }}{{ option.unit
        }}<template v-if="Number(option.qty_stage) > 1"
          >，步长 {{ option.qty_stage }}</template
        ></small
      >
      <p v-if="invalid" class="configuration-invalid" role="alert">
        {{ invalid }}
      </p>
    </div>
    <label v-else-if="type === 3" class="configuration-toggle"
      ><input
        :id="`configuration-${option.id}`"
        type="checkbox"
        :checked="Boolean(modelValue)"
        @change="
          emit(
            'update:modelValue',
            ($event.target as HTMLInputElement).checked
              ? (choices[0]?.id ?? '')
              : '',
          )
        "
      />
      开启 {{ option.option_name }}</label
    >
    <div v-else-if="type === 5 && families.length" class="os-controls">
      <Monitor
        v-if="family?.label.toLowerCase().includes('windows')"
        :size="20"
      /><Terminal v-else :size="20" />
      <select
        :id="`configuration-${option.id}`"
        :aria-label="`${option.option_name} 系列`"
        class="ui-input"
        :value="family?.key"
        @change="changeFamily"
      >
        <option v-for="f in families" :key="f.key" :value="f.key">
          {{ f.label }}
        </option>
      </select>
      <select
        :value="modelValue"
        :aria-label="`${option.option_name} 版本`"
        class="ui-input"
        @change="input"
      >
        <option
          v-for="child in family?.children"
          :key="Number(child.id)"
          :value="child.id"
        >
          {{ child.version || child.option_name }}
        </option>
      </select>
    </div>
    <div
      v-else-if="type === 12 && regions.length"
      class="configuration-choices region-choices"
    >
      <label
        v-for="choice in regions"
        :key="choice.id"
        :class="[
          'configuration-choice',
          { selected: String(modelValue) === String(choice.id) },
        ]"
        ><input
          type="radio"
          :name="`config-${option.id}`"
          :value="choice.id"
          :checked="String(modelValue) === String(choice.id)"
          @change="emit('update:modelValue', choice.id)"
        /><span v-if="choice.flag" class="region-flag">{{ choice.flag }}</span
        ><span>{{ choice.label }}</span></label
      >
    </div>
    <div
      v-else-if="[2, 6, 8, 10, 13, 20].includes(type)"
      :class="['configuration-choices', { 'plain-radio': type === 2 }]"
    >
      <label
        v-for="choice in choices"
        :key="choice.id"
        :class="[
          'configuration-choice',
          { selected: String(modelValue) === String(choice.id) },
        ]"
        ><input
          type="radio"
          :name="`config-${option.id}`"
          :value="choice.id"
          :checked="String(modelValue) === String(choice.id)"
          @change="emit('update:modelValue', choice.id)" /><span>{{
          choice.label
        }}</span
        ><Check
          v-if="type !== 2 && String(modelValue) === String(choice.id)"
          :size="14"
      /></label>
    </div>
    <select
      v-else
      :id="`configuration-${option.id}`"
      :value="modelValue"
      class="ui-input"
      @change="input"
      required
    >
      <option v-for="choice in choices" :key="choice.id" :value="choice.id">
        {{ choice.label }}
      </option>
    </select>
  </div>
</template>
<style scoped>
.configuration-control {
  min-width: 0;
}
.configuration-choices {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
.configuration-choice {
  display: flex;
  gap: 8px;
  align-items: center;
  padding: 8px 12px;
  min-height: 36px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  cursor: pointer;
  color: var(--text-primary);
}
.configuration-choice input {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
}
.configuration-choice:focus-within {
  outline: 2px solid var(--color-focus-ring);
  outline-offset: 2px;
}
.configuration-choice.selected {
  color: var(--brand);
  background: var(--brand-soft);
  border-color: var(--brand);
}
.plain-radio .configuration-choice {
  border: 0;
  padding-left: 0;
  background: transparent;
}
.plain-radio input {
  position: static;
  opacity: 1;
  width: auto;
  height: auto;
}
.region-choices .configuration-choice {
  min-width: 200px;
  height: 40px;
}
.region-flag {
  font-size: 22px;
  line-height: 1;
}
.os-controls {
  display: flex;
  align-items: center;
  gap: 10px;
}
.os-controls select {
  width: auto;
  min-width: 130px;
}
.os-controls > svg {
  color: var(--brand);
  flex-shrink: 0;
}
.quantity-control {
  display: grid;
  gap: 8px;
  max-width: 520px;
}
.quantity-control > input {
  width: 100%;
  accent-color: var(--brand);
}
.quantity-entry {
  display: flex;
  gap: 8px;
  align-items: center;
}
.quantity-entry input {
  width: 110px;
}
.range-hint {
  color: var(--text-secondary);
}
.configuration-invalid {
  color: var(--danger);
  margin: 0;
  font-size: 12px;
}
.configuration-toggle {
  display: flex;
  align-items: center;
  gap: 8px;
}
@media (max-width: 600px) {
  .os-controls {
    flex-wrap: wrap;
  }
  .os-controls select {
    flex: 1;
    min-width: 100px;
  }
  .region-choices {
    flex-direction: column;
  }
  .region-choices .configuration-choice {
    width: 100%;
    min-width: 0;
  }
}
</style>
