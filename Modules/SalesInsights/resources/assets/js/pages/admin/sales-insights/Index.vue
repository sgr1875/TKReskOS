<script lang="ts" setup>
import { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend } from 'chart.js'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { overview, products, stock } from '@/modules/salesinsights/api/salesInsights.api.ts'
import type { ProductsReport, SalesOverview, StockReport } from '@/modules/salesinsights/contracts/salesInsights.ts'
import { formatCount, formatRupees, todayIst } from '@/modules/salesinsights/utils/format.ts'

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip, Legend)

const dateFrom = ref(todayIst())
const dateTo = ref(todayIst())
const sort = ref<'quantity' | 'revenue'>('quantity')
const search = ref('')

const loading = ref(false)
const error = ref<string | null>(null)
const data = ref<SalesOverview | null>(null)
const productReport = ref<ProductsReport | null>(null)
const stockReport = ref<StockReport | null>(null)

const chartCanvas = ref<HTMLCanvasElement | null>(null)
let chart: Chart | null = null

// Each request carries the latest filters. A slower earlier response must not overwrite a newer one.
let requestId = 0

function errorMessage(e: unknown): string {
  const body = (e as { response?: { data?: { errors?: Record<string, string[]>; message?: string } } }).response?.data

  if (body?.errors) return Object.values(body.errors).flat().join(' ')

  return body?.message ?? 'Could not load sales data.'
}

async function load() {
  const id = ++requestId
  loading.value = true
  error.value = null

  try {
    const query = { date_from: dateFrom.value, date_to: dateTo.value }
    const [o, p, s] = await Promise.all([
      overview(query),
      products({ ...query, sort: sort.value, limit: 20, q: search.value.trim().length >= 2 ? search.value.trim() : undefined }),
      stock({}),
    ])

    if (id !== requestId) return

    data.value = o.data.body
    productReport.value = p.data.body
    stockReport.value = s.data.body
    drawChart()
  } catch (e) {
    if (id === requestId) error.value = errorMessage(e)
  } finally {
    if (id === requestId) loading.value = false
  }
}

function drawChart() {
  if (!chartCanvas.value || !data.value) return

  chart?.destroy()
  chart = new Chart(chartCanvas.value, {
    type: 'bar',
    data: {
      labels: data.value.daily.map((d) => d.day),
      datasets: [
        {
          label: 'Gross sales',
          data: data.value.daily.map((d) => Number(d.gross_sales)),
          backgroundColor: '#2E7D32',
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
    },
  })
}

watch([dateFrom, dateTo, sort], load)

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(load, 300)
})

onMounted(load)

onBeforeUnmount(() => {
  clearTimeout(searchTimer)
  chart?.destroy()
})
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardText>
        <VRow dense>
          <VCol cols="12" md="3">
            <VTextField v-model="dateFrom" type="date" label="From" density="compact" hide-details />
          </VCol>
          <VCol cols="12" md="3">
            <VTextField v-model="dateTo" type="date" label="To" density="compact" hide-details />
          </VCol>
          <VCol cols="12" md="3">
            <VSelect
              v-model="sort"
              :items="[
                { title: 'Most units sold', value: 'quantity' },
                { title: 'Most revenue', value: 'revenue' },
              ]"
              label="Rank products by"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="12" md="3">
            <VTextField v-model="search" label="Search product" density="compact" hide-details clearable />
          </VCol>
        </VRow>
        <VAlert v-if="error" type="error" variant="tonal" class="mt-4">{{ error }}</VAlert>
      </VCardText>
    </VCard>

    <VRow v-if="data">
      <VCol v-for="kpi in [
        { label: 'Bills', value: formatCount(data.summary.bills) },
        { label: 'Gross sales', value: formatRupees(data.summary.gross_sales) },
        { label: 'Paid', value: formatRupees(data.summary.paid_sales) },
        { label: 'Unpaid', value: formatRupees(data.summary.unpaid_sales) },
        { label: 'Guests', value: formatCount(data.summary.guests) },
        { label: 'Average bill', value: formatRupees(data.summary.average_bill) },
      ]" :key="kpi.label" cols="6" md="2">
        <VCard>
          <VCardText>
            <div class="text-caption text-medium-emphasis">{{ kpi.label }}</div>
            <div class="text-h6">{{ kpi.value }}</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="mt-4">
      <VCardTitle>Daily sales</VCardTitle>
      <VCardText>
        <div style="height: 260px">
          <canvas ref="chartCanvas" />
        </div>
        <div v-if="data && data.daily.length === 0" class="text-medium-emphasis mt-2">No sales in this period.</div>
      </VCardText>
    </VCard>

    <VRow class="mt-2">
      <VCol cols="12" md="6">
        <VCard>
          <VCardTitle>Top products</VCardTitle>
          <VTable density="compact">
            <thead>
              <tr>
                <th>Product</th>
                <th class="text-end">Units</th>
                <th class="text-end">Revenue</th>
                <th class="text-end">Bills</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="item in productReport?.items ?? []" :key="item.product_id">
                <td>{{ item.product ?? `#${item.product_id}` }}</td>
                <td class="text-end">{{ formatCount(item.units_sold) }}</td>
                <td class="text-end">{{ formatRupees(item.revenue) }}</td>
                <td class="text-end">{{ item.bills }}</td>
              </tr>
              <tr v-if="productReport && productReport.items.length === 0">
                <td colspan="4" class="text-medium-emphasis">No products sold in this period.</td>
              </tr>
            </tbody>
          </VTable>
        </VCard>
      </VCol>

      <VCol cols="12" md="6">
        <VCard class="mb-4">
          <VCardTitle>Payments</VCardTitle>
          <VTable density="compact">
            <thead>
              <tr>
                <th>Method</th>
                <th class="text-end">Payments</th>
                <th class="text-end">Amount</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in data?.payments ?? []" :key="row.method">
                <td>{{ row.method }}</td>
                <td class="text-end">{{ row.payments }}</td>
                <td class="text-end">{{ formatRupees(row.amount) }}</td>
              </tr>
            </tbody>
          </VTable>
        </VCard>

        <VCard>
          <VCardTitle>Stock alerts</VCardTitle>
          <VCardText>
            <div class="text-subtitle-2">Out of stock</div>
            <div v-if="!stockReport?.out_of_stock.length" class="text-medium-emphasis mb-2">None</div>
            <div v-for="row in stockReport?.out_of_stock ?? []" :key="`o-${row.ingredient}`">
              {{ row.ingredient ?? '-' }}
            </div>
            <div class="text-subtitle-2 mt-3">Low stock</div>
            <div v-if="!stockReport?.low_stock.length" class="text-medium-emphasis">None</div>
            <div v-for="row in stockReport?.low_stock ?? []" :key="`l-${row.ingredient}`">
              {{ row.ingredient ?? '-' }}: {{ formatCount(row.current_stock) }} left (alert at {{ formatCount(row.alert_quantity) }})
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VOverlay :model-value="loading" contained class="align-center justify-center" persistent>
      <VProgressCircular indeterminate />
    </VOverlay>
  </div>
</template>
