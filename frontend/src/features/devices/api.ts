import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api, post, put } from '../../services/api/client'
import type { Device } from '../../types/hr'

export type PairingCode = { code: string; expires_at: string; ttl_seconds: number; device: Device }

export function useDevices() {
  return useQuery({ queryKey: ['devices'], queryFn: () => api<{ data: Device[] }>('/admin/devices').then((r) => r.data), refetchInterval: 30_000 })
}

export function useSaveDevice(id?: string) {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (input: { name: string; location_label: string | null }) =>
      id ? put<{ data: Device }>(`/admin/devices/${id}`, input) : post<{ data: Device }>('/admin/devices', input),
    onSuccess: () => client.invalidateQueries({ queryKey: ['devices'] }),
  })
}

export function usePairingCode() {
  return useMutation({ mutationFn: (id: string) => post<PairingCode>(`/admin/devices/${id}/pairing-code`) })
}

export function useRevokeDevice() {
  const client = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => post<{ data: Device }>(`/admin/devices/${id}/revoke`),
    onSuccess: () => client.invalidateQueries({ queryKey: ['devices'] }),
  })
}

export type ZoneInput = { latitude: number; longitude: number; radius_m: number }

export function useDeviceZone(id: string) {
  const client = useQueryClient()
  const done = () => client.invalidateQueries({ queryKey: ['devices'] })
  return {
    save: useMutation({ mutationFn: (input: ZoneInput) => put<{ data: Device }>(`/admin/devices/${id}/zone`, input), onSuccess: done }),
    remove: useMutation({ mutationFn: () => api<{ data: Device }>(`/admin/devices/${id}/zone`, { method: 'DELETE' }), onSuccess: done }),
  }
}
