import { StrictMode } from "react";
import { createRoot } from "react-dom/client";
import "bootstrap/dist/css/bootstrap.min.css";
import "bootstrap-icons/font/bootstrap-icons.min.css";
import App from "./App";
import type { AppConfig } from "./types/app";

// The only entry point of the frontend. templates/spa.html.twig renders <div id="app" data-props="...">. This file
// mounts the app there with that config. The routes, including the login and registration, are in App.tsx.
const container = document.getElementById("app");
if (!container) {
    throw new Error('The page has no element with the id "app".');
}

const config: AppConfig = JSON.parse(container.dataset.props ?? "{}");

createRoot(container).render(
    <StrictMode>
        <App {...config} />
    </StrictMode>,
);
