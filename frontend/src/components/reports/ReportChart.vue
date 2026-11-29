<template>
  <div class="report-chart">
    <canvas ref="canvasRef" />
    <!-- Overlay slot — e.g. StockDonutChart's center %/label text sits on
         top of a doughnut via this, instead of being baked into the base
         wrapper (that detail is specific to one use case, not generic). -->
    <div v-if="$slots.default" class="report-chart__overlay">
      <slot />
    </div>
  </div>
</template>

<script setup>
  import { ref, onMounted, onBeforeUnmount, watch } from 'vue'
  import {
    Chart,
    LineElement,
    BarElement,
    ArcElement,
    PointElement,
    LineController,
    BarController,
    DoughnutController,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    Filler
  } from 'chart.js'

  // Registered once, covers every chart type any report page needs — this
  // is what replaces each page separately importing/registering an
  // overlapping-but-different subset of the same Chart.js pieces.
  Chart.register(
    LineElement,
    BarElement,
    ArcElement,
    PointElement,
    LineController,
    BarController,
    DoughnutController,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    Filler
  )

  const props = defineProps({
    type: { type: String, required: true }, // 'line' | 'bar' | 'doughnut'
    // Chart.js `data` object (labels/datasets) — callers build their own
    // datasets/colors (e.g. via themeColor() from '@/utils/themeColor'),
    // this wrapper only owns the canvas lifecycle, not chart content.
    data: { type: Object, required: true },
    options: { type: Object, default: () => ({}) }
  })

  const canvasRef = ref(null)
  let chart = null

  function build() {
    if (!canvasRef.value) return
    chart = new Chart(canvasRef.value, {
      type: props.type,
      data: props.data,
      options: props.options
    })
  }

  function destroy() {
    chart?.destroy()
    chart = null
  }

  onMounted(build)
  onBeforeUnmount(destroy)

  // Every report page replaces `data`/`options` wholesale after each
  // load() (new arrays/objects, not in-place mutation of what Chart.js
  // already holds) — destroy+rebuild is what each page's own draw*Chart()
  // already did and stays correct here; a finer-grained chart.update() in
  // place would require callers to mutate the existing dataset arrays
  // instead, which none of the migrated pages do.
  watch(
    () => [props.type, props.data, props.options],
    () => {
      destroy()
      build()
    },
    { deep: true }
  )
</script>

<style scoped>
  .report-chart {
    position: relative;
    width: 100%;
    height: 100%;
  }

  .report-chart canvas {
    width: 100% !important;
    height: 100% !important;
  }

  .report-chart__overlay {
    position: absolute;
    inset: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    pointer-events: none;
  }
</style>
