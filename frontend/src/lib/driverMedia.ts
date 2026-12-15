/** Phone-side image helpers for the driver PWA (brief §11: photos ≤ 300 KB before upload). */

export const MAX_PHOTO_BYTES = 300 * 1024

function loadImage(file: Blob): Promise<HTMLImageElement> {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => { URL.revokeObjectURL(url); resolve(img) }
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Could not read the photo.')) }
    img.src = url
  })
}

function canvasToBlob(canvas: HTMLCanvasElement, quality: number): Promise<Blob | null> {
  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality))
}

/**
 * Resize and re-encode a camera photo as JPEG until it is at most `maxBytes`.
 * Files already small enough (or that the browser cannot decode) are returned unchanged.
 */
export async function compressPhoto(file: File, maxBytes = MAX_PHOTO_BYTES): Promise<File> {
  if (file.size <= maxBytes || !file.type.startsWith('image/')) return file

  let img: HTMLImageElement
  try {
    img = await loadImage(file)
  } catch {
    return file
  }

  let maxSide = 1600
  let quality = 0.8
  for (let attempt = 0; attempt < 8; attempt++) {
    const scale = Math.min(1, maxSide / Math.max(img.naturalWidth, img.naturalHeight))
    const canvas = document.createElement('canvas')
    canvas.width = Math.max(1, Math.round(img.naturalWidth * scale))
    canvas.height = Math.max(1, Math.round(img.naturalHeight * scale))
    const ctx = canvas.getContext('2d')
    if (!ctx) return file
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height)

    const blob = await canvasToBlob(canvas, quality)
    if (blob && (blob.size <= maxBytes || attempt === 7)) {
      const name = file.name.replace(/\.[^.]+$/, '') + '.jpg'
      return new File([blob], name, { type: 'image/jpeg', lastModified: Date.now() })
    }
    if (quality > 0.5) quality -= 0.1
    else maxSide = Math.round(maxSide * 0.8)
  }

  return file
}
