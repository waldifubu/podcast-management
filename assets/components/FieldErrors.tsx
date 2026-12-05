import { Form } from "react-bootstrap";
import type { FieldErrorsProps } from "../types/components";

/**
 * Shows the server-side validation errors of a field. Place it after a Form.Control that has isInvalid set.
 */
export default function FieldErrors({ errors }: FieldErrorsProps) {
    if (!errors || errors.length === 0) {
        return null;
    }

    return (
        <Form.Control.Feedback type="invalid">
            {errors.map((error) => (
                <div key={error}>{error}</div>
            ))}
        </Form.Control.Feedback>
    );
}
