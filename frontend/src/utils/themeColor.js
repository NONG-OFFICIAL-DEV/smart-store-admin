// Read a Vuetify theme color at runtime as an rgb() string, so a Chart.js
// dataset's colors match the live theme (light/dark, accent choice)
// instead of hardcoded hex values — the inconsistency every report page's
// chart setup had except StockDonutChart.vue, which this was lifted from.
export function themeColor(name) {
  const raw = getComputedStyle(document.documentElement)
    .getPropertyValue(`--v-theme-${name}`)
    .trim()
  // Vuetify stores colors as "R G B" triplets.
  return raw ? `rgb(${raw})` : '#ccc'
}
