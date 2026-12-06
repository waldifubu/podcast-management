import { Badge } from "react-bootstrap";
import type { StatusBadgeProps } from "../types/components";

export default function StatusBadge({ status }: StatusBadgeProps) {
    return <Badge bg={status === "published" ? "success" : "secondary"}>{status === "published" ? "Published" : "Draft"}</Badge>;
}
