import axios from "axios";
import Swal from "sweetalert2";
import { http } from "../spa/http";
import type { ValidationProblem } from "../types/api";

const escapeHtml = (text: string): string =>
    text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");

/**
 * Posts a publish or unpublish request. When the server lists missing data (422), a dialog shows each problem.
 * Returns true when the status changed.
 */
export const changePublication = async (url: string, csrfToken: string, subject: string, publishing: boolean): Promise<boolean> => {
    try {
        await http.post(url, { _token: csrfToken });
        await Swal.fire({
            icon: "success",
            title: publishing ? `${subject} published` : `${subject} unpublished`,
            showConfirmButton: false,
            timer: 1500,
        });
        return true;
    } catch (error) {
        if (axios.isAxiosError<ValidationProblem>(error) && error.response?.status === 422) {
            const items = (error.response.data.violations ?? []).map((violation) => `<li>${escapeHtml(violation.title)}</li>`).join("");
            await Swal.fire({
                icon: "warning",
                title: error.response.data.title ?? `The ${subject.toLowerCase()} cannot be published yet.`,
                html: `<p class="mb-2">Please complete:</p><ul class="text-start mb-0">${items}</ul>`,
            });
        } else {
            await Swal.fire({
                icon: "error",
                title: "The status was not changed",
                text: axios.isAxiosError(error) && error.response?.status === 403 ? "The page has expired. Reload it and try again." : "Please try again later.",
            });
        }
        return false;
    }
};
