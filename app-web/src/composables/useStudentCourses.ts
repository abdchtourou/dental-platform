import { computed } from 'vue'
import { useQueries } from '@tanstack/vue-query'
import { fetchSubscription, type StudentTask, type SubscriptionDetail } from '@/api/student'
import { useSessionStore } from '@/stores/session'
import { useBookings } from './useBookings'
import { useStudentStatus } from './useStudentStatus'

/** A task of the course: `task` is null until the student fills it in. */
export interface CourseTask {
  definitionId: number
  name: string
  /** The most patients the admins allow. */
  cap: number
  task: StudentTask | null
  required: number
  done: number
}
export interface StudentCourse {
  id: number
  name: string
  subscription: SubscriptionDetail
  tasks: CourseTask[]
  ready: number
  required: number
  done: number
}

const sum = <T>(items: T[], of: (item: T) => number) => items.reduce((n, item) => n + of(item), 0)

/** The courses the student subscribed to, with their tasks and the finished cases. */
export function useStudentCourses() {
  const session = useSessionStore()
  const { courseSubscriptions, subscriptions } = useStudentStatus()

  const details = useQueries({
    queries: computed(() =>
      courseSubscriptions.value.map((s) => ({
        queryKey: ['student', 'subscription', s.id],
        queryFn: () => fetchSubscription(s.id),
      })),
    ),
  })
  const doneBookings = useBookings('done')

  const all = computed(() => [subscriptions, doneBookings])
  const error = computed(
    () =>
      all.value.find((q) => q.isError.value)?.error.value ??
      details.value.find((q) => q.isError)?.error ??
      null,
  )
  const pending = computed(
    () =>
      !error.value &&
      (subscriptions.data.value === undefined ||
        // Without the finished cases every course would show 0 for a moment.
        doneBookings.isLoading.value ||
        details.value.some((q) => q.data === undefined)),
  )
  const fetching = computed(
    () => all.value.some((q) => q.isFetching.value) || details.value.some((q) => q.isFetching),
  )
  function refetch() {
    for (const q of all.value) if (q.isError.value) void q.refetch()
    for (const q of details.value) if (q.isError) void q.refetch()
  }

  const doneByTask = computed(() => {
    const counts = new Map<number, number>()
    for (const b of doneBookings.data.value?.items ?? []) {
      const id = b.task?.id
      if (id !== undefined) counts.set(id, (counts.get(id) ?? 0) + 1)
    }
    return counts
  })

  const courses = computed<StudentCourse[]>(() =>
    details.value.flatMap(({ data }) => {
      if (!data?.course) return []
      const tasks: CourseTask[] = [
        ...data.tasks.map((task) => ({
          definitionId: task.definition_id,
          name: task.task_name,
          cap: task.max_patients,
          task,
          required: task.required_patients,
          done: doneByTask.value.get(task.id) ?? 0,
        })),
        ...data.available_templates.map((template) => ({
          definitionId: template.id,
          name: template.task_name,
          cap: template.patients_per_task,
          task: null,
          required: template.patients_per_task,
          done: 0,
        })),
      ].sort((a, b) => a.definitionId - b.definitionId)
      return [
        {
          id: data.id,
          name: data.course.name,
          subscription: data,
          tasks,
          ready: data.tasks.length,
          required: sum(tasks, (task) => task.required),
          done: sum(tasks, (task) => task.done),
        },
      ]
    }),
  )

  const ready = computed(() => sum(courses.value, (c) => c.ready))
  const required = computed(() => sum(courses.value, (c) => c.required))
  const done = computed(() => sum(courses.value, (c) => c.done))

  /** What patients can book now: the rule of the backend's DoctorDirectoryService. */
  const openTasks = computed(() =>
    courses.value
      .filter((c) => c.subscription.state === 'active')
      .flatMap((c) => c.tasks)
      .flatMap(({ task }) =>
        task && task.status === 'open' && task.seats_remaining > 0 ? [task] : [],
      ),
  )
  /** The admins can hide a student's card; the student has no switch for it. */
  const hidden = computed(() => session.student?.card_visibility === false)
  const published = computed(() => !hidden.value && openTasks.value.length > 0)

  /** Bookings carry the task only. */
  function courseOfTask(taskId: number | undefined): string | undefined {
    return courses.value.find((c) => c.tasks.some(({ task }) => task && task.id === taskId))?.name
  }

  return {
    courses,
    pending,
    error,
    fetching,
    refetch,
    ready,
    required,
    done,
    openTasks,
    hidden,
    published,
    courseOfTask,
  }
}
