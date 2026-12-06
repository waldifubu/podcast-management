import { Alert, Button, Form } from "react-bootstrap";
import { Link } from "react-router";
import AuthLayout from "../components/AuthLayout";
import { useAppConfig } from "../spa/config";
import { paths } from "../spa/paths";

/** The login page. The form posts to the server, where the firewall checks the credentials and the CSRF token. */
export default function LoginPage() {
    const { loginCsrfToken, lastUsername, loginError } = useAppConfig().auth;

    return (
        <AuthLayout
            title="Log in"
            footer={
                <>
                    No account yet? <Link to={paths.register()}>Create one</Link>
                </>
            }
        >
            <title>Log in | Podcast Management</title>
            {loginError && <Alert variant="danger">{loginError}</Alert>}
            <Form method="post" action={paths.login()}>
                <input type="hidden" name="_csrf_token" value={loginCsrfToken} />
                <Form.Group className="mb-3" controlId="email">
                    <Form.Label>Email address</Form.Label>
                    <Form.Control type="email" name="email" defaultValue={lastUsername} autoComplete="email" required autoFocus />
                </Form.Group>
                <Form.Group className="mb-4" controlId="password">
                    <Form.Label>Password</Form.Label>
                    <Form.Control type="password" name="password" autoComplete="current-password" required />
                </Form.Group>
                <Button type="submit" variant="primary" className="w-100">
                    Log in
                </Button>
            </Form>
        </AuthLayout>
    );
}
