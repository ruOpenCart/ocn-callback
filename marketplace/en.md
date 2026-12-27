# OCN: Callback requests

## Short description

Collect callback requests and mark them as handled in the admin panel.

## Description

The form asks shoppers for a phone number and consent in the default store. Only staff with permission to modify the module can see requests below its settings. Check the list manually because the module sends no email alerts.

Requires OpenCart 4.1.0.4 and PHP 8.1 or later. Upload `ocn_callback.ocmod.zip` through **Extensions → Installer**. Install the extension under **Modules**, then open **OCN → Callback requests**.

Publish an article about how you use phone numbers and select it in the settings. Enable the module and add the form to the relevant layouts. After a successful submission the same session must wait 60 seconds before sending another request.

> You use this software at your own risk. The author accepts no liability whatsoever.
>
> Restrict access to phone numbers and set a retention period. Uninstalling the module leaves the requests table in place. Restoring settings may overwrite current values. Keep an independent backup of files and the database. Test on a staging store first. Apply changes to a live store only if you understand the consequences.

[Documentation in Russian](https://opencart.name/projects/ai-simple/modules/callback) · [GitHub](https://github.com/ruOpenCart/ocn-callback)
