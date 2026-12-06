import { Card, Spinner } from "react-bootstrap";
import type { LoadingCardProps } from "../types/components";

export default function LoadingCard({ text }: LoadingCardProps) {
    return (
        <Card body className="shadow-sm text-center py-5">
            <Spinner role="status" className="mb-2" />
            <div className="text-body-secondary">{text}</div>
        </Card>
    );
}
