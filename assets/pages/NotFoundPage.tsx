import { Alert } from "react-bootstrap";
import { paths } from "../spa/paths";
import LinkButton from "../components/LinkButton";

/** Shown for a path that no route of the SPA matches. */
export default function NotFoundPage() {
    return (
        <>
            <title>Page not found | Podcast Management</title>
            <Alert variant="warning">
                <Alert.Heading as="h1" className="h5">
                    Page not found
                </Alert.Heading>
                <p>This page does not exist.</p>
                <LinkButton to={paths.home()} variant="outline-secondary">
                    Back to the list
                </LinkButton>
            </Alert>
        </>
    );
}
