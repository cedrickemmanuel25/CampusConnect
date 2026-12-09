import { http } from '@/services/http/client'
import type { HealthResponse } from '@/types/api'

export async function fetchHealth(signal?: AbortSignal): Promise<HealthResponse> {
  const { data } = await http.get<HealthResponse>('/health', { signal })
  return data
}
