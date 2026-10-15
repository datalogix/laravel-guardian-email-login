@php($field = $identifierKey->field())
<tk:page.auth.magic-link
    identifier:name="login"
    :identifier="$identifierKey->value"
    :identifier:label="$field['label']"
    :identifier:placeholder="$field['placeholder']"
    :identifier:autocomplete="$field['autocomplete']"
    :identifier:mask="$field['mask']"
    :login-url="guardian()->loginUrl() ?: false"
    :confirm-email="$token ? $email : null"
/>
