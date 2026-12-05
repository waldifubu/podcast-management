import { Card, Col, Container, Row } from "react-bootstrap";
import type { AuthLayoutProps } from "../types/components";

export default function AuthLayout({ title, children, footer }: AuthLayoutProps) {
    return (
        <Container as="main" className="d-flex min-vh-100 align-items-center py-4">
            <Row className="w-100 justify-content-center mx-0">
                <Col xs={12} sm={10} md={7} lg={5} xl={4}>
                    <Card className="shadow-sm">
                        <Card.Body className="p-4">
                            <p className="text-primary fw-semibold mb-2">Podcast Management</p>
                            <Card.Title as="h1" className="h3 mb-4">
                                {title}
                            </Card.Title>
                            {children}
                        </Card.Body>
                        {footer && <Card.Footer className="text-center small py-3">{footer}</Card.Footer>}
                    </Card>
                </Col>
            </Row>
        </Container>
    );
}
