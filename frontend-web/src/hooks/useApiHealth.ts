import { useEffect, useState } from 'react'
import { fetchHealth } from '@/services/api/health'
import { toApiError } from '@/services/http/client'
import type { HealthResponse } from '@/types/api'

type HealthState =
  { state: 'loading' } | { state: 'ok'; data: HealthResponse } | { state: 'error'; message: string }

export function useApiHealth(): HealthState {
  const [result, setResult] = useState<HealthState>({ state: 'loading' })

  useEffect(() => {
    const controller = new AbortController()
    fetchHealth(controller.signal)
      .then((data) => setResult({ state: 'ok', data }))
      .catch((error: unknown) => {
        if (controller.signal.aborted) return
        const apiError = toApiError(error)
        setResult({ state: 'error', message: `${apiError.kind} (${apiError.status})` })
      })
    return () => controller.abort()
  }, [])

  return result
}
