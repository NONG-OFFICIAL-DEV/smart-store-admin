import { defineStore } from 'pinia'
import {
  getAllModifierGroupTemplatesApi,
  createModifierGroupTemplateApi,
  updateModifierGroupTemplateApi,
  deleteModifierGroupTemplateApi
} from '../api/modifierGroupTemplateService'

// Platform-owned modifier group templates — the super-admin "system
// modifier groups" page's data, kept entirely separate from
// modifierGroupStore (a tenant's own copies). See ModifierGroupTemplate.php.
export const useModifierGroupTemplateStore = defineStore('modifierGroupTemplate', {
  state: () => ({
    templates: [],
    pagination: {},
    loading: false
  }),

  actions: {
    async fetchTemplates(filters) {
      this.loading = true
      try {
        const res = await getAllModifierGroupTemplatesApi(filters)
        this.templates = res.data.data
        this.pagination = res.data.meta
        return { items: res.data.data, total: res.data.meta.total }
      } finally {
        this.loading = false
      }
    },
    async createTemplate(data) {
      return createModifierGroupTemplateApi(data)
    },
    async updateTemplate(id, data) {
      return updateModifierGroupTemplateApi(id, data)
    },
    async deleteTemplate(id) {
      await deleteModifierGroupTemplateApi(id)
      this.templates = this.templates.filter(item => item.id !== id)
    }
  }
})
