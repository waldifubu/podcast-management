import { Alert, Button, Form } from "react-bootstrap";
import AuthLayout from "../components/AuthLayout";
import type { LoginPageProps } from "../types/pages";

export default function LoginPage({ csrfToken, lastUsername, error, loginUrl, registerUrl }: LoginPageProps) {
    return (
        <AuthLayout
            title="Log in"
            footer={
                <>
                    No account yet? <a href={registerUrl}>Create one</a>
                </>
            }
        >
            {error && <Alert variant="danger">{error}</Alert>}
            <Form method="post" action={loginUrl}>
                <input type="hidden" name="_csrf_token" value={csrfToken} />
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
