import { Alert, Button, Container } from "react-bootstrap";
import { useRouteError } from "react-router";

/** Shown when a route fails to render, for example when its chunk cannot be loaded after a deployment. */
export default function RouteError() {
    const error = useRouteError();
    console.error(error);

    return (
        <Container className="py-4">
            <Alert variant="danger">
                <Alert.Heading as="h1" className="h5">
                    Something went wrong
                </Alert.Heading>
                <p>The page could not be shown. Reload the page and try again.</p>
                <Button variant="outline-danger" onClick={() => window.location.reload()}>
                    Reload
                </Button>
            </Alert>
        </Container>
    );
}
