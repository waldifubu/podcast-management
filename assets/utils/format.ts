// Formats values for display. The UI is English, so the dates use English formats.

const dateTimeFormat = new Intl.DateTimeFormat("en", { dateStyle: "medium", timeStyle: "short" });
const dateFormat = new Intl.DateTimeFormat("en", { dateStyle: "medium" });

/** Formats an ISO 8601 date with time, or returns "–" for null. */
export const formatDateTime = (iso: string | null): string => (iso === null ? "–" : dateTimeFormat.format(new Date(iso)));

/** Formats an ISO 8601 date without the time, or returns "–" for null. */
export const formatDate = (iso: string | null): string => (iso === null ? "–" : dateFormat.format(new Date(iso)));

/** "Fiction › Drama" for a subcategory, "Fiction" for a top-level category, "–" for none. */
export const formatCategory = (category: string | null, parentCategory: string | null): string =>
    category === null ? "–" : parentCategory !== null ? `${parentCategory} › ${category}` : category;

/** "full" becomes "Full". */
export const capitalize = (value: string): string => value.charAt(0).toUpperCase() + value.slice(1);

/** "3:25" for 205 seconds, "1:02:03" for 3723 seconds. */
export const formatDuration = (seconds: number): string => {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor((seconds % 3600) / 60);
    const rest = String(seconds % 60).padStart(2, "0");
    return hours > 0 ? `${hours}:${String(minutes).padStart(2, "0")}:${rest}` : `${minutes}:${rest}`;
};

/** "2.4 MB" for 2_400_000 bytes. */
export const formatFileSize = (bytes: number): string => {
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    const units = ["KB", "MB", "GB"];
    let value = bytes / 1024;
    let unit = 0;
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024;
        unit++;
    }
    return `${value.toFixed(1)} ${units[unit]}`;
};
