import { useNavigate, useParams } from "react-router";
import LoadFailedAlert from "../components/LoadFailedAlert";
import LoadingCard from "../components/LoadingCard";
import PersonForm from "../components/PersonForm";
import { useUserConfig } from "../spa/config";
import { api, paths } from "../spa/paths";
import { useApiResource } from "../spa/useApiResource";
import type { FormPageProps } from "../types/pages";
import type { Person, PersonFormValues } from "../types/person";

const toFormValues = (person: Person): PersonFormValues => ({
    name: person.name,
    group: person.group,
    role: person.role,
    href: person.href ?? "",
    img: person.img ?? "",
});

/**
 * Creates a person (/person/create), or edits one (/person/edit/:personId). In edit mode the page loads the person
 * first, then shows the same form, which saves with PUT instead of POST.
 */
export default function PersonFormPage({ mode }: FormPageProps) {
    const { personId = "" } = useParams();
    const navigate = useNavigate();
    const { csrfTokens, personGroups } = useUserConfig();
    const state = useApiResource<Person>(mode === "edit" ? api.person(personId) : null);

    const form = (initialValues: PersonFormValues) => (
        <PersonForm
            mode={mode}
            submitUrl={mode === "create" ? api.persons() : api.person(personId)}
            submitMethod={mode === "create" ? "POST" : "PUT"}
            csrfToken={csrfTokens.person}
            groups={personGroups}
            cancelTo={paths.persons()}
            onSaved={() => navigate(paths.persons())}
            initialValues={initialValues}
        />
    );

    if (mode === "create") {
        return (
            <>
                <title>Create person | Podcast Management</title>
                {form({ name: "", group: "Cast", role: "Host", href: "", img: "" })}
            </>
        );
    }

    return (
        <>
            <title>Edit person | Podcast Management</title>
            {state.status === "loading" && <LoadingCard text="Loading the person…" />}
            {state.status === "failed" && <LoadFailedAlert subject="Person" notFound={state.notFound} backTo={paths.persons()} backLabel="Back to the list" />}
            {state.status === "loaded" && <div key={personId}>{form(toFormValues(state.data))}</div>}
        </>
    );
}
