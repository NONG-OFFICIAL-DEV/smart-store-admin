import { defineStore } from 'pinia'
import {
  getAllCategoryTemplatesApi,
  createCategoryTemplateApi,
  updateCategoryTemplateApi,
  deleteCategoryTemplateApi
} from '../api/categoryService'

// Platform-owned category templates (hybrid category model) — the
// super-admin "system categories" page's data, kept entirely separate
// from categoryStore (a tenant's own copies). See CategoryTemplate.php.
export const useCategoryTemplateStore = defineStore('categoryTemplate', {
  state: () => ({
    templates: [],
    pagination: {},
    loading: false
  }),

  actions: {
    async fetchTemplates(filters) {
      this.loading = true
      try {
        const res = await getAllCategoryTemplatesApi(filters)
        this.templates = res.data.data
        this.pagination = res.data.meta
        return { items: res.data.data, total: res.data.meta.total }
      } finally {
        this.loading = false
      }
    },
    async createTemplate(data) {
      return createCategoryTemplateApi(data)
    },
    async updateTemplate(id, data) {
      return updateCategoryTemplateApi(id, data)
    },
    async deleteTemplate(id) {
      await deleteCategoryTemplateApi(id)
      this.templates = this.templates.filter(item => item.id !== id)
    }
  }
})
