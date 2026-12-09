import { Link as InertiaLink, router, usePage } from "@inertiajs/react";
import type { ComponentProps, ReactNode } from "react";

type LinkProps = Omit<ComponentProps<typeof InertiaLink>, "href"> & {
    to: string;
    children?: ReactNode;
};

type NavigateOptions = {
    replace?: boolean;
};

export function Link({ to, children, ...props }: LinkProps) {
    return (
        <InertiaLink href={to} {...props}>
            {children}
        </InertiaLink>
    );
}

export function useNavigate() {
    return (to: string | number, options: NavigateOptions = {}) => {
        if (typeof to === "number") {
            window.history.go(to);
            return;
        }

        router.visit(to, { replace: options.replace });
    };
}

export function useLocation() {
    const { url } = usePage();
    const parsedUrl = new URL(url, window.location.origin);
    return {
        pathname: parsedUrl.pathname,
        search: parsedUrl.search,
        hash: parsedUrl.hash,
    };
}

export function useSearchParams(): [URLSearchParams] {
    const { search } = useLocation();

    return [new URLSearchParams(search)];
}
