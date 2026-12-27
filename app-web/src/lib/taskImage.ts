import { TASK_IMAGE_MAX_BYTES, TASK_IMAGE_TYPES } from '@/api/student'

/** The server keeps no more than this, so anything larger is only a slower upload. */
const MAX_SIDE = 1600

/**
 * A photo ready to upload, or null when it can't be used. Phone photos are often over the server's 3 MB,
 * so large ones are scaled down here first.
 */
export async function prepareTaskImage(file: File): Promise<File | null> {
  if (!TASK_IMAGE_TYPES.includes(file.type)) return null
  let bitmap: ImageBitmap
  try {
    bitmap = await createImageBitmap(file)
  } catch {
    return null // not really an image
  }
  const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height))
  if (scale === 1 && file.size <= TASK_IMAGE_MAX_BYTES) return file

  const canvas = document.createElement('canvas')
  canvas.width = Math.round(bitmap.width * scale)
  canvas.height = Math.round(bitmap.height * scale)
  canvas.getContext('2d')?.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
  bitmap.close()
  const blob = await new Promise<Blob | null>((done) => canvas.toBlob(done, 'image/jpeg', 0.85))
  if (!blob || blob.size > TASK_IMAGE_MAX_BYTES) return null
  return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' })
}
