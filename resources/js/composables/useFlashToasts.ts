export function useFlashToasts() {
    const page = useAppPage()
    const { success, error, info } = useToast()

    // A new response brings a new flash object, so the same words twice in a row are two toasts.
    watch(
        () => {
            const { flash } = page.props

            return [flash, flash.message ?? '', flash.error ?? '', flash.status ?? ''] as const
        },
        ([flash, message, messageError, status], previousValues) => {
            const [, previousMessage, previousError, previousStatus] = previousValues?.[0] === flash ? previousValues : []

            if (message !== '' && message !== previousMessage) {
                success({ title: message })
            }

            if (messageError !== '' && messageError !== previousError) {
                error({ title: messageError })
            }

            if (status !== '' && status !== previousStatus) {
                info({ title: status })
            }
        },
        { immediate: true }
    )
}
