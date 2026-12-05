export function registerNotificationToast(Alpine) {
    const stack = new Set();
    const resizeObserver = new ResizeObserver(positionToasts);

    function positionToasts() {
        let offset = 0;
        for (const toast of stack) {
            const height = toast.offsetHeight;
            toast.style.setProperty('--toast-offset', `${offset}px`);
            if (height) offset += height + 8;
        }
    }

    Alpine.data('notificationToast', (duration) => ({
        visible: true,
        timer: null,
        init() {
            const toast = this.$el;
            if (!toast.closest('dialog')) {
                stack.add(toast);
                resizeObserver.observe(toast);
                positionToasts();
            }
            this.scheduleClose();
        },
        destroy() {
            this.pauseClose();
            const toast = this.$el;
            resizeObserver.unobserve(toast);
            stack.delete(toast);
            positionToasts();
        },
        scheduleClose() {
            this.pauseClose();
            if (duration > 0) this.timer = setTimeout(() => this.close(), duration);
        },
        pauseClose() {
            clearTimeout(this.timer);
        },
        close() {
            this.pauseClose();
            this.visible = false;
        },
    }));
}
