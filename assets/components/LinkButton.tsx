import { Link } from "react-router";
import type { LinkButtonProps } from "../types/components";

/**
 * A router link that looks like a react-bootstrap Button. <Button as={Link}> does not type-check,
 * because the polymorphic "as" prop of react-bootstrap does not accept the Link component.
 */
export default function LinkButton({ to, variant = "primary", size, className, children }: LinkButtonProps) {
    const classes = ["btn", `btn-${variant}`, size ? `btn-${size}` : null, className].filter(Boolean).join(" ");

    return (
        <Link to={to} className={classes}>
            {children}
        </Link>
    );
}
