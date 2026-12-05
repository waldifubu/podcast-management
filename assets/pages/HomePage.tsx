import { Button, Container, Form, Navbar } from "react-bootstrap";
import type { HomePageProps } from "../types/pages";

export default function HomePage({ email, homeUrl, logoutUrl, logoutCsrfToken }: HomePageProps) {
    return (
        <>
            <Navbar bg="body" className="shadow-sm">
                <Container>
                    <Navbar.Brand href={homeUrl} className="text-primary fw-semibold">
                        Podcast Management
                    </Navbar.Brand>
                    <Form method="post" action={logoutUrl} className="d-flex align-items-center gap-3">
                        <Navbar.Text>{email}</Navbar.Text>
                        <input type="hidden" name="_csrf_token" value={logoutCsrfToken} />
                        <Button type="submit" variant="outline-secondary" size="sm">
                            Log out
                        </Button>
                    </Form>
                </Container>
            </Navbar>
            <Container as="main" className="py-4">
                <h1 className="h3">Your podcasts</h1>
                <p className="text-body-secondary">You are logged in. Podcast management will appear here.</p>
            </Container>
        </>
    );
}
