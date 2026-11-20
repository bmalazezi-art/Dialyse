import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CheckCircle2 } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Shows the session flash "success" message for a few seconds. */
export function FlashToast() {
    const { flash } = usePage<SharedData>().props;
    const [message, setMessage] = useState<string | null>(null);

    useEffect(() => {
        if (!flash?.success) return;
        setMessage(flash.success);
        const timer = setTimeout(() => setMessage(null), 3000);
        return () => clearTimeout(timer);
    }, [flash]);

    if (!message) return null;

    return (
        <div
            role="status"
            className="bg-foreground text-background fixed right-4 bottom-20 z-50 flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm shadow-lg md:bottom-4"
        >
            <CheckCircle2 className="size-4 text-green-400" />
            {message}
        </div>
    );
}
