import { Store } from 'lucide-react';
import type { LucideProps } from 'lucide-react';
import { cn } from '@/lib/utils';

export default function AppLogoIcon({ className, ...props }: LucideProps) {
    return (
        <Store
            aria-hidden="true"
            {...props}
            className={cn(className, 'fill-none')}
        />
    );
}
