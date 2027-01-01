import { TASK_IMAGE_MAX_BYTES, TASK_IMAGE_TYPES } from '@/api/student'
import { shrinkImage } from './shrinkImage'

/** The server keeps no more than this, so anything larger is only a slower upload. */
const MAX_SIDE = 1600

/**
 * A photo ready to upload, or null when it can't be used. Phone photos are often over the server's 3 MB,
 * so large ones are scaled down here first.
 */
export async function prepareTaskImage(file: File): Promise<File | null> {
  if (!TASK_IMAGE_TYPES.includes(file.type)) return null
  return shrinkImage(file, MAX_SIDE, TASK_IMAGE_MAX_BYTES)
}
