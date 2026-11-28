/** Whether the publish review is open. One dialog per project page, mounted by its layout. */
const open = ref(false)

export function usePublishDialog() {
  return {
    open,
    review: (): void => {
      open.value = true
    },
  }
}
