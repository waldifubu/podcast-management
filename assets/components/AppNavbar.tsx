import { Button, Container, Form, Nav, Navbar } from "react-bootstrap";
import { Link } from "react-router";
import { useUserConfig } from "../spa/config";
import { paths } from "../spa/paths";

/**
 * The navigation bar above all pages of the SPA (like MyNavbar of the old project).
 * Logout is a form post, because the firewall handles it on the server.
 */
export default function AppNavbar() {
    const { user } = useUserConfig();

    return (
        <header>
            <Navbar bg="body" className="shadow-sm">
                <Container>
                    <Navbar.Brand as={Link} to={paths.home()} className="text-primary fw-semibold">
                        Podcast Management
                    </Navbar.Brand>
                    <Nav className="me-auto ms-3">
                        <Nav.Link as={Link} to={paths.home()}>
                            Podcasts
                        </Nav.Link>
                        <Nav.Link as={Link} to={paths.persons()}>
                            People
                        </Nav.Link>
                    </Nav>
                    <Form method="post" action={user.logoutUrl} className="d-flex align-items-center gap-3">
                        <Navbar.Text>{user.email}</Navbar.Text>
                        <input type="hidden" name="_csrf_token" value={user.logoutCsrfToken} />
                        <Button type="submit" variant="outline-secondary" size="sm">
                            Log out
                        </Button>
                    </Form>
                </Container>
            </Navbar>
        </header>
    );
}
