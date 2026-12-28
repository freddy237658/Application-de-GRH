import { BrowserQRCodeReader } from '@zxing/browser'

// Caméra frontale de la tablette : un seul flux sert à lire le QR et à prendre la photo.

export async function openCamera(video: HTMLVideoElement): Promise<MediaStream> {
  const stream = await navigator.mediaDevices.getUserMedia({
    audio: false,
    video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 720 } },
  })
  video.srcObject = stream
  video.muted = true
  video.playsInline = true
  await video.play()
  return stream
}

export function closeCamera(stream: MediaStream | null): void {
  stream?.getTracks().forEach((t) => t.stop())
}

const reader = new BrowserQRCodeReader()
let scanCanvas: HTMLCanvasElement | null = null

/** Tente de lire un QR sur l'image courante. Renvoie null si aucun code n'est visible. */
export function scanFrame(video: HTMLVideoElement): string | null {
  if (video.readyState < 2 || !video.videoWidth) return null
  scanCanvas ??= document.createElement('canvas')
  // Image réduite : plus rapide sur une tablette d'entrée de gamme, suffisante pour un badge.
  const scale = Math.min(1, 640 / video.videoWidth)
  scanCanvas.width = Math.round(video.videoWidth * scale)
  scanCanvas.height = Math.round(video.videoHeight * scale)
  const ctx = scanCanvas.getContext('2d', { willReadFrequently: true })
  if (!ctx) return null
  ctx.drawImage(video, 0, 0, scanCanvas.width, scanCanvas.height)
  try {
    return reader.decodeFromCanvas(scanCanvas).getText()
  } catch {
    return null
  }
}

/** Photo de pointage : JPEG 640×480 recadré au centre (cible 30 à 50 Ko, cahier §4.5). */
export function capturePhoto(video: HTMLVideoElement, quality = 0.7): Promise<Blob | null> {
  if (video.readyState < 2 || !video.videoWidth) return Promise.resolve(null)
  const canvas = document.createElement('canvas')
  canvas.width = 640
  canvas.height = 480
  const ctx = canvas.getContext('2d')
  if (!ctx) return Promise.resolve(null)
  const ratio = 640 / 480
  let sw = video.videoWidth
  let sh = sw / ratio
  if (sh > video.videoHeight) { sh = video.videoHeight; sw = sh * ratio }
  ctx.drawImage(video, (video.videoWidth - sw) / 2, (video.videoHeight - sh) / 2, sw, sh, 0, 0, 640, 480)
  return new Promise((resolve) => canvas.toBlob((b) => resolve(b), 'image/jpeg', quality))
}

/** Signal sonore court (succès ou refus), si l'organisation l'a activé. */
export function beep(ok: boolean): void {
  try {
    const AudioCtx = window.AudioContext ?? (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext
    if (!AudioCtx) return
    const ctx = new AudioCtx()
    const osc = ctx.createOscillator()
    const gain = ctx.createGain()
    osc.frequency.value = ok ? 880 : 220
    gain.gain.value = 0.15
    osc.connect(gain).connect(ctx.destination)
    osc.start()
    osc.stop(ctx.currentTime + (ok ? 0.15 : 0.4))
    osc.onended = () => void ctx.close()
  } catch {
    // Pas de son : le retour visuel suffit.
  }
}
