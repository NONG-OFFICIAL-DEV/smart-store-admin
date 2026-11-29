import http from './api'

export const getAllBranchProductOverridesApi = filters =>
  http.get('/v1/branch-product-overrides', { params: filters })
export const getBranchProductOverrideByIdApi = id =>
  http.get(`/v1/branch-product-overrides/${id}`)
export const createBranchProductOverrideApi = data =>
  http.post('/v1/branch-product-overrides', data)
export const updateBranchProductOverrideApi = (id, data) =>
  http.put(`/v1/branch-product-overrides/${id}`, data)
export const deleteBranchProductOverrideApi = id =>
  http.delete(`/v1/branch-product-overrides/${id}`)
