import { Alert, Button, Form } from "react-bootstrap";
import AuthLayout from "../components/AuthLayout";
import FieldErrors from "../components/FieldErrors";
import type { RegisterPageProps } from "../types/pages";

export default function RegisterPage({ csrfToken, email, errors, registerUrl, loginUrl }: RegisterPageProps) {
    return (
        <AuthLayout
            title="Create an account"
            footer={
                <>
                    Already registered? <a href={loginUrl}>Log in</a>
                </>
            }
        >
            {errors.form?.map((error) => (
                <Alert variant="danger" key={error}>
                    {error}
                </Alert>
            ))}
            <Form method="post" action={registerUrl}>
                <input type="hidden" name="_csrf_token" value={csrfToken} />
                <Form.Group className="mb-3" controlId="email">
                    <Form.Label>Email address</Form.Label>
                    <Form.Control
                        type="email"
                        name="email"
                        defaultValue={email}
                        autoComplete="email"
                        isInvalid={!!errors.email}
                        required
                        autoFocus
                    />
                    <FieldErrors errors={errors.email} />
                </Form.Group>
                <Form.Group className="mb-3" controlId="password">
                    <Form.Label>Password</Form.Label>
                    <Form.Control
                        type="password"
                        name="password"
                        autoComplete="new-password"
                        minLength={8}
                        isInvalid={!!errors.password}
                        required
                    />
                    <Form.Text muted>At least 8 characters.</Form.Text>
                    <FieldErrors errors={errors.password} />
                </Form.Group>
                <Form.Group className="mb-4" controlId="passwordConfirmation">
                    <Form.Label>Repeat password</Form.Label>
                    <Form.Control
                        type="password"
                        name="passwordConfirmation"
                        autoComplete="new-password"
                        isInvalid={!!errors.passwordConfirmation}
                        required
                    />
                    <FieldErrors errors={errors.passwordConfirmation} />
                </Form.Group>
                <Button type="submit" variant="primary" className="w-100">
                    Create account
                </Button>
            </Form>
        </AuthLayout>
    );
}
