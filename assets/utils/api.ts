import axios from "axios";
import Swal from "sweetalert2";
import type { FieldErrorMap, ValidationProblem } from "../types/api";

/** Maps the violations of a 422 response to form fields. "keywords[0]" counts as "keywords". */
export const toFieldErrors = <F extends string>(problem: ValidationProblem): FieldErrorMap<F> => {
    const errors: FieldErrorMap<F> = {};
    for (const violation of problem.violations ?? []) {
        const field = violation.propertyPath.replace(/\[.*$/, "") as F;
        (errors[field] ??= []).push(violation.title);
    }
    return errors;
};

/**
 * Shows the error of a failed save request. Returns the field errors of a 422 response, or an empty object.
 */
export const handleSaveError = async <F extends string>(error: unknown, subject: string): Promise<FieldErrorMap<F>> => {
    if (axios.isAxiosError<ValidationProblem>(error) && error.response?.status === 422) {
        await Swal.fire({ icon: "error", title: "Please check the form", text: "Some fields are not valid." });
        return toFieldErrors<F>(error.response.data);
    }

    const status = axios.isAxiosError(error) ? error.response?.status : undefined;
    await Swal.fire({
        icon: "error",
        title: `The ${subject} was not saved`,
        text: status === 403 ? "The form has expired. Reload the page and try again." : "Please try again later.",
    });
    return {};
};
