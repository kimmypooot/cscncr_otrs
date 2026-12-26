import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { undo } from '@/routes';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        const token = data.undo;

        toast[data.type](
            data.message,
            token
                ? {
                      duration: 30000,
                      action: {
                          label: 'Undo',
                          onClick: () =>
                              router.post(
                                  undo().url,
                                  { token },
                                  // An open form must start again from what is saved now.
                                  {
                                      preserveScroll: true,
                                      preserveState: 'errors',
                                  },
                              ),
                      },
                  }
                : undefined,
        );
    });
}
