<template>
  <v-row density="compact" class="mb-4">
    <v-col cols="12">
      <v-card rounded="xl" border elevation="0" class="pa-5">
        <div class="d-flex align-center justify-space-between mb-5">
          <div>
            <div class="text-body-large font-weight-bold">
              {{ t('order_report.top_products') }}
            </div>
            <div class="text-body-small text-medium-emphasis">
              {{ t('order_report.top_products_subtitle') }}
            </div>
          </div>
          <v-btn-toggle
            v-model="productMode"
            mandatory
            density="compact"
            rounded="lg"
            variant="outlined"
            color="primary"
            size="x-small"
          >
            <v-btn value="qty" size="x-small">{{ t('order_report.by_qty') }}</v-btn>
            <v-btn value="revenue" size="x-small">{{ t('order_report.state.revenue') }}</v-btn>
          </v-btn-toggle>
        </div>

        <div v-if="topProducts.length > 0">
          <!-- Top 3 podium -->
          <v-row density="compact" class="mb-4">
            <v-col
              v-for="(product, i) in topProducts.slice(0, 3)"
              :key="'top-' + product.name"
              cols="12"
              sm="4"
            >
              <v-card
                rounded="xl"
                elevation="0"
                :class="['top-product-podium pa-4', ['podium-gold', 'podium-silver', 'podium-bronze'][i]]"
              >
                <div class="d-flex align-center mb-2 podium-header">
                  <span class="podium-medal">{{ ['🥇', '🥈', '🥉'][i] }}</span>
                  <span class="text-body-medium font-weight-bold podium-name">
                    {{ product.name }}
                  </span>
                </div>
                <div class="text-title-large font-weight-bold">
                  {{ productMode === 'qty' ? product.qty : format(product.revenue) }}
                </div>
                <div class="text-body-small text-medium-emphasis">
                  {{ productMode === 'qty' ? t('order_report.sold') : t('order_report.revenue') }}
                </div>
              </v-card>
            </v-col>
          </v-row>

          <!-- Remaining list -->
          <v-row density="compact">
            <v-col
              v-for="(product, i) in topProducts.slice(3)"
              :key="product.name"
              cols="12"
              sm="6"
              md="4"
            >
              <div class="d-flex align-center mb-1" style="gap: 8px">
                <span class="text-body-small font-weight-bold" style="width: 20px; text-align: right; opacity: 0.35">
                  {{ i + 4 }}
                </span>
                <span
                  class="text-body-medium"
                  style="flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap"
                >
                  {{ product.name }}
                </span>
                <span class="text-body-small text-medium-emphasis">
                  {{ productMode === 'qty' ? product.qty + ' ' + t('order_report.sold') : format(product.revenue) }}
                </span>
              </div>
              <div class="product-bar-track">
                <div
                  class="product-bar-fill"
                  :style="`width:${product.pct}%;background:${productBarColors[(i + 3) % productBarColors.length]}`"
                />
              </div>
            </v-col>
          </v-row>
        </div>

        <div v-else class="d-flex flex-column align-center justify-center pa-10" style="gap: 8px">
          <v-icon icon="mdi-receipt-text-remove-outline" size="44" color="grey-lighten-1" />
          <div class="text-body-medium text-medium-emphasis">{{ $t('products.empty') }}</div>
          <div class="text-body-small text-disabled">No orders were placed during this period</div>
        </div>
      </v-card>
    </v-col>
  </v-row>
</template>

<script setup>
  import { useI18n } from 'vue-i18n'
  import { useCurrency } from '@/composables/useCurrency_v2.js'

  const { t } = useI18n()
  const { format } = useCurrency()

  defineProps({
    topProducts: { type: Array, default: () => [] } // already sorted + pct'd by the parent
  })

  const productMode = defineModel('productMode', { default: 'qty' })

  const productBarColors = ['#378ADD', '#1D9E75', '#BA7517', '#D85A30', '#7F77DD', '#888780']
</script>

<style scoped>
  .product-bar-track {
    height: 5px;
    background: rgba(0, 0, 0, 0.06);
    border-radius: 4px;
    overflow: hidden;
    margin-bottom: 10px;
  }
  .product-bar-fill {
    height: 100%;
    border-radius: 4px;
    transition: width 0.5s cubic-bezier(0.4, 0, 0.2, 1);
  }
  .top-product-podium {
    background: rgba(var(--v-theme-on-surface), 0.04) !important;
    border: 1px solid rgba(var(--v-theme-on-surface), 0.08) !important;
    transition: box-shadow 0.2s;
  }
  .podium-gold {
    border-color: rgba(255, 193, 7, 0.35) !important;
  }
  .podium-silver {
    border-color: rgba(var(--v-theme-on-surface), 0.12) !important;
  }
  .podium-bronze {
    border-color: rgba(180, 100, 30, 0.25) !important;
  }
  .podium-header {
    gap: 8px;
    margin-bottom: 8px;
  }
  .podium-medal {
    font-size: 20px;
    line-height: 1;
    flex-shrink: 0;
  }
  .podium-name {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
</style>
