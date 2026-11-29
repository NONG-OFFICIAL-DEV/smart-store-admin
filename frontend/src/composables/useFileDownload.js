import { ref } from 'vue'
import { useAppUtils } from '@/composables/useAppUtils'

// Extracted from SaleReport.vue's exportExcel() — the Blob/createObjectURL/
// synthetic-<a>-click/revokeObjectURL sequence every future report export
// should reuse instead of re-inlining, paired with the same notif()
// success/error messaging.
export function useFileDownload() {
  const { notif } = useAppUtils()
  const downloading = ref(false)

  function saveBlob(data, filename) {
    const url = URL.createObjectURL(new Blob([data]))
    const link = document.createElement('a')
    link.href = url
    link.download = filename
    link.click()
    URL.revokeObjectURL(url)
  }

  // `requestFn` must return an axios response with `responseType: 'blob'`
  // already set by the caller (e.g. exportOrdersApi).
  async function download(requestFn, filename, messages = {}) {
    downloading.value = true
    try {
      const res = await requestFn()
      saveBlob(res.data, filename)
      notif(messages.success ?? 'Exported successfully', { type: 'success' })
    } catch {
      notif(messages.error ?? 'Export failed', { type: 'error' })
    } finally {
      downloading.value = false
    }
  }

  return { downloading, download, saveBlob }
}
