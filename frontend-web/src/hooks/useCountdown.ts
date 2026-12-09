import { useCallback, useEffect, useState } from 'react'

/** Compte à rebours en secondes (limitation de connexion, délai de renvoi du code). */
export function useCountdown(): [number, (seconds: number) => void] {
  const [remaining, setRemaining] = useState(0)

  useEffect(() => {
    if (remaining <= 0) return
    const timer = window.setTimeout(() => setRemaining((s) => s - 1), 1000)
    return () => window.clearTimeout(timer)
  }, [remaining])

  const start = useCallback((seconds: number) => setRemaining(Math.max(0, Math.ceil(seconds))), [])
  return [remaining, start]
}
