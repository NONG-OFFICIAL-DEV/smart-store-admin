import http from './api'

// Modifier group templates — index/show are reachable by any authenticated
// tenant user (browsing "+ Add from templates"); store/update/destroy are
// superadmin-only (route middleware). Mirrors categoryService.js's own
// template functions.
export const getAllModifierGroupTemplatesApi = filters =>
  http.get('/v1/modifier-group-templates', { params: filters })
export const getModifierGroupTemplateByIdApi = id =>
  http.get(`/v1/modifier-group-templates/${id}`)
export const createModifierGroupTemplateApi = data =>
  http.post('/v1/modifier-group-templates', data)
export const updateModifierGroupTemplateApi = (id, data) =>
  http.put(`/v1/modifier-group-templates/${id}`, data)
export const deleteModifierGroupTemplateApi = id =>
  http.delete(`/v1/modifier-group-templates/${id}`)
