/** Whether the publish review is open. One dialog per project page, mounted by its layout. */
const open = ref(false)
/** Whether the publish asks every visitor again, also when nothing new is asked (0028). */
const askAgain = ref(false)

const show = (asking: boolean): void => {
  askAgain.value = asking
  open.value = true
}

export function usePublishDialog() {
  return {
    open,
    askAgain,
    review: (): void => show(false),
    /** The review of a live project with nothing to publish but the question itself. */
    reviewAskAgain: (): void => show(true),
  }
}
