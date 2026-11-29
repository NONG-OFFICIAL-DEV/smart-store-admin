import http from './api'

export const getAllCategoriesApi = filters =>
  http.get('/v1/categories', { params: filters })
export const getCategoryByIdApi = id => http.get(`/v1/categories/${id}`)
export const createCategoryApi = data => http.post('/v1/categories', data)
export const updateCategoryApi = (id, data) =>
  http.put(`/v1/categories/${id}`, data)
export const deleteCategoryApi = id => http.delete(`/v1/categories/${id}`)
export const reorderCategoriesApi = orderedIds =>
  http.post('/v1/categories/reorder', { ordered_ids: orderedIds })
export const deleteCategoryWithReassignmentApi = (id, reassignTo) =>
  http.post(`/v1/categories/${id}/delete-with-reassignment`, { reassign_to: reassignTo })

// "+ Add from templates" — copies a platform category_templates row into
// the caller's own categories (see CategoryService::createFromTemplate()).
export const createCategoryFromTemplateApi = templateId =>
  http.post(`/v1/categories/from-template/${templateId}`)

// Category templates (hybrid category model) — index/show are reachable
// by any authenticated tenant user (browsing "+ Add from templates");
// store/update/destroy are superadmin-only (route middleware).
export const getAllCategoryTemplatesApi = filters =>
  http.get('/v1/category-templates', { params: filters })
export const getCategoryTemplateByIdApi = id =>
  http.get(`/v1/category-templates/${id}`)
export const createCategoryTemplateApi = data =>
  http.post('/v1/category-templates', data)
export const updateCategoryTemplateApi = (id, data) =>
  http.put(`/v1/category-templates/${id}`, data)
export const deleteCategoryTemplateApi = id =>
  http.delete(`/v1/category-templates/${id}`)
