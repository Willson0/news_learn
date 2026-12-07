<script>
import { fetchInstruments } from '@/api/resources'

export default {
  name: 'MaterialChips',
  props: {
    modelValue: { type: String, default: 'all' },
  },
  emits: ['update:modelValue'],
  data() {
    return {
      items: [{ key: 'all', label: 'Все' }],
    }
  },
  async mounted() {
    this.items.push(...await fetchInstruments().catch(() => []))
  },
  methods: {
    select(key) {
      this.$emit('update:modelValue', key)
    },
  },
}
</script>

<template>
  <div class="chips no-scrollbar">
    <button
      v-for="item in items"
      :key="item.key"
      type="button"
      class="chip"
      :class="{ 'chip--active': modelValue === item.key }"
      @click="select(item.key)"
    >
      <span class="chip__label">{{ item.label }}</span>
      <img v-if="item.icon_url" :src="item.icon_url" alt="" class="chip__icon" />
    </button>
  </div>
</template>

<style scoped>
.chips {
  display: flex;
  gap: 4px;
  align-items: center;
  height: 56px;
  padding: 4px;
  border-radius: var(--radius-card);
  background: var(--color-surface-muted);
  overflow-x: auto;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  height: 48px;
  padding: 0 12px;
  border-radius: var(--radius-chip);
  color: var(--color-text);
  white-space: nowrap;
  flex-shrink: 0;
}

.chip--active {
  background: var(--gradient-accent-purple);
}

.chip__label {
  font-size: var(--font-size-base);
}

.chip__icon {
  width: 16px;
  height: 16px;
  flex-shrink: 0;
}
</style>
