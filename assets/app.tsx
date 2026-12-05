import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "bootstrap/dist/css/bootstrap.min.css";
import "./app.css";
import HomePage from "./pages/HomePage";
import LoginPage from "./pages/LoginPage";
import RegisterPage from "./pages/RegisterPage";
import type { PageRegistry } from "./types/pages";

const pages: PageRegistry = {
    home: HomePage,
    login: LoginPage,
    register: RegisterPage,
};

const container = document.getElementById("app");

if (container) {
    const Page = pages[container.dataset.page ?? ""];
    if (!Page) {
        throw new Error(`Unknown page "${container.dataset.page}".`);
    }
    const props = JSON.parse(container.dataset.props ?? "{}");

    createRoot(container).render(
        <StrictMode>
            <Page {...props} />
        </StrictMode>,
    );
}
