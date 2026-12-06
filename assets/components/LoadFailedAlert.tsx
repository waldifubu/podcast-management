import { Alert } from "react-bootstrap";
import type { LoadFailedAlertProps } from "../types/components";
import LinkButton from "./LinkButton";

/** Tells the user that a podcast or an episode does not exist (404) or could not be loaded. */
export default function LoadFailedAlert({ subject, notFound, backTo, backLabel }: LoadFailedAlertProps) {
    return (
        <Alert variant="danger">
            <Alert.Heading as="h1" className="h5">
                {notFound ? `${subject} not found` : `The ${subject.toLowerCase()} could not be loaded`}
            </Alert.Heading>
            <p>{notFound ? `The ${subject.toLowerCase()} does not exist or was deleted.` : "Please try again later."}</p>
            <LinkButton to={backTo} variant="outline-danger">
                {backLabel}
            </LinkButton>
        </Alert>
    );
}
