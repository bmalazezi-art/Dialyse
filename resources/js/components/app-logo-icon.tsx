import { SVGAttributes } from 'react';

/** Droplet mark for the dialysis unit. */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M12 2.5c-.3 0-.6.14-.8.38C9.4 5.1 5 10.6 5 14.5a7 7 0 0 0 14 0c0-3.9-4.4-9.4-6.2-11.62A1 1 0 0 0 12 2.5Zm-2.6 12.1a.9.9 0 0 1 .9.9 2.2 2.2 0 0 0 2.2 2.2.9.9 0 1 1 0 1.8 4 4 0 0 1-4-4 .9.9 0 0 1 .9-.9Z" />
        </svg>
    );
}
