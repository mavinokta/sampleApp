<?php

declare(strict_types=1);

/**
 * UserMng Module — User Account & Security Management Language File (German - de)
 *
 * Shared by `lang('UserMng.xxx')` (PHP / HTML) and `useI18n().t('UserMng.xxx')` (Vue 3 SPA).
 */
return [
    // Page Titles
    'module_name' => 'Benutzerverwaltung',
    'module_title' => 'Benutzerverwaltung',
    'title' => 'Benutzerverwaltung',
    'list_title' => 'Benutzerliste',
    'permission_title' => 'Benutzerberechtigungen',
    'basic_info_title' => 'Grundinformationen',
    'account_settings' => 'Kontoeinstellungen',
    'user_group' => 'Benutzergruppe',
    'account_info' => 'Kontoinformationen',
    'personal_info' => 'Persönliche Informationen',

    // Actions
    'new_user' => 'Neuer Benutzer',
    'new_group' => 'Neue Gruppe hinzufügen',
    'edit_user' => 'Benutzer bearbeiten',
    'delete_user' => 'Benutzer löschen',
    'manage_permissions' => 'Berechtigungen verwalten',

    // Table Headers
    'id' => 'ID',
    'username' => 'Benutzername',
    'name' => 'Vorname',
    'lastName' => 'Nachname',
    'password' => 'Passwort',
    'password_confirm' => 'Passwort bestätigen',
    'email' => 'E-Mail',
    'phone' => 'Telefon',
    'age' => 'Alter',
    'gender' => 'Geschlecht',
    'country' => 'Land',
    'city' => 'Stadt',
    'status' => 'Status',
    'actions' => 'Aktionen',
    'name_surname' => 'Vor- und Nachname',
    'email_phone' => 'E-Mail / Telefon',
    'education_job' => 'Ausbildung / Beruf',
    'age_gender' => 'Alter / Geschlecht',
    'country_city' => 'Land / Stadt',
    'showing_records' => 'Gesamt {0}, es werden {1} Einträge angezeigt',
    'all' => 'Alle',
    'search' => 'Suchen',
    'reset' => 'Zurücksetzen',
    'edit' => 'Bearbeiten',
    'delete' => 'Löschen',
    'profession' => 'Beruf',
    'license' => 'Führerschein',
    'lang_filter' => 'Sprache',
    'phone_label' => 'Telefon',
    'email_label' => 'E-Mail',
    'age_label' => 'Alter',
    'name_label' => 'Name',
    'education' => 'Ausbildung',
    // Status Labels
    'active' => 'Aktiv',
    'inactive' => 'Inaktiv',

    // Messages
    'delete_confirm' => 'Möchten Sie diesen Benutzer wirklich löschen?',
    'delete_success' => 'Benutzer wurde erfolgreich gelöscht',
    'delete_error' => 'Fehler beim Löschen des Benutzers',
    'confirm_title' => 'Sind Sie sicher?',
    'confirm_text' => 'Dieser Benutzer wird dauerhaft gelöscht!',
    'yes_delete' => 'Ja, löschen!',
    'deleted' => 'Gelöscht!',
    'deleted_message' => 'Der Benutzer wurde gelöscht.',
    'error' => 'Fehler!',
    'error_message' => 'Etwas ist schiefgelaufen',
    'delete_denied' => 'Sie haben keine Berechtigung, Benutzer zu löschen',
    'profile_not_found' => 'Benutzerprofil nicht gefunden',
    'profile_update_success' => 'Benutzerprofil wurde erfolgreich aktualisiert',
    'profile_update_error' => 'Fehler beim Aktualisieren des Benutzerprofils: {0}',
    'image_upload_failed' => 'Profilfoto konnte nicht hochgeladen werden.',
    'email_not_specified' => 'E-Mail nicht angegeben',
    'update_profile_btn' => 'Profilinformationen aktualisieren',
    'form_validation_error' => 'Bitte überprüfen Sie alle Formularfelder',
    'ok' => 'OK',
    'ajax_error' => 'Beim Aktualisieren des Benutzers ist ein Fehler aufgetreten',

    // IziToast Messages
    'izitoast' => [
        'success' => 'Erfolg',
        'addsuccess' => 'Datensatz erfolgreich erstellt',
        'editsuccess' => 'Datensatz erfolgreich aktualisiert',
        'deletesuccess' => 'Datensatz erfolgreich gelöscht',
        'error' => 'Fehler aufgetreten',
        'norecord' => 'Datensatz nicht gefunden',
        'validation' => 'Validierungsfehler',
        'no_access' => 'Zugriff verweigert'
    ],

    // Add module messages
    'addmodul' => [
        'create_success' => 'Benutzer wurde erfolgreich erstellt',
        'create_error' => 'Fehler beim Erstellen des Benutzers',
        'create_denied' => 'Sie haben keine Berechtigung, Benutzer anzulegen',
        'user_creation_failed' => 'Benutzerkonto konnte nicht erstellt werden',
        'add_title' => 'Neuen Benutzer hinzufügen',
        'create_user' => 'Benutzer erstellen',
        'username' => 'Benutzername',
        'username_required' => 'Benutzername erforderlich (3–30 Zeichen)',
        'username_placeholder' => 'maxmustermann123',
        'email' => 'E-Mail',
        'email_required_valid' => 'Eine gültige E-Mail-Adresse ist erforderlich',
        'email_placeholder' => 'beispiel@email.de',
        'password' => 'Passwort',
        'password_required' => 'Das Passwort muss mindestens 8 Zeichen lang sein',
        'password_placeholder' => 'Sicheres Passwort eingeben',
        'password_confirm' => 'Passwort bestätigen',
        'password_confirm_required' => 'Die Passwortbestätigung ist erforderlich',
        'password_confirm_matches' => 'Die Passwörter stimmen nicht überein',
        'password_confirm_placeholder' => 'Passwort wiederholen',
        'first_name' => 'Vorname',
        'first_name_required' => 'Vorname ist erforderlich (2–50 Zeichen)',
        'account_info' => 'Kontoinformationen',
        'personal_info' => 'Persönliche Informationen',
        'account_settings' => 'Kontoeinstellungen',
        'user_active' => 'Benutzer aktiv',
        'user_active_help' => 'Wenn aktiviert, kann sich der Benutzer am System anmelden.',
        'user_group' => 'Benutzergruppe',
        'select_group' => 'Gruppe auswählen (Optional)',
        'user_group_help' => 'Wählen Sie eine Benutzergruppe aus, um Berechtigungen zuzuweisen.',
        'back' => 'Zurück',
        'clear' => 'Leeren',
    ],

    'permission_update_success' => 'Berechtigungen wurden erfolgreich aktualisiert',
    'permission_update_error' => 'Fehler beim Aktualisieren der Berechtigungen',
    'no_users_found' => 'Keine Benutzer gefunden',

    // Search
    'search_placeholder' => 'Benutzer suchen...',
    'reset_search' => 'Suche zurücksetzen',

    // Permissions
    'groups_section' => 'Benutzergruppen',
    'permissions_section' => 'Direkte Berechtigungen',
    'update_permissions' => 'Berechtigungen aktualisieren',
    'cancel' => 'Abbrechen',
    'yetkiler' => 'Berechtigungen',
    'notes_coming_soon' => 'Notizen folgen in Kürze.',
    'permissions_list' => [
        'select_groups' => 'Wählen Sie die Gruppen aus, denen dieser Benutzer angehört',
        'assign_direct' => 'Diesem Benutzer direkte Berechtigungen zuweisen',
        'show_all' => 'Alle anzeigen',
        'search' => 'Berechtigungen suchen...',
    ],

    // Tabs
    'tab' => [
        'profile' => 'Profil',
        'career' => 'Karriere',
        'notes' => 'Notizen',
        'security' => 'Sicherheit',
        'permissions' => 'Berechtigungen',
    ],

    // Profile Edit
    'profile' => [
        'title' => 'Profilinformationen',
        'basic_info' => 'Grundinformationen',
        'contact_info' => 'Kontaktinformationen',
        'address_info' => 'Adressinformationen',
        'personal_info' => 'Persönliche Informationen',
        'save' => 'Änderungen speichern',
        'update_success' => 'Profil erfolgreich aktualisiert',
        'update_error' => 'Fehler beim Aktualisieren des Profils',
    ],

    // Profile Image
    'profile_image' => [
        'title' => 'Profilbild',
        'change_from' => 'Profilbild ändern über',
        'max_size' => 'Max. Größe: 2 MB',
        'take_photo' => 'Foto aufnehmen',
        'new_image' => 'Neues Bild'
    ],
    // Profile Edit Tab
    'edit_profile' => [
        'profile_picture' => 'Profilbild',
        'upload' => 'Hochladen',
        'camera' => 'Kamera',
        'allowed_formats' => 'Erlaubte Formate: JPG, JPEG, PNG, WEBP. Max.: 2 MB',
        'first_name' => 'Vorname',
        'last_name' => 'Nachname',
        'gender' => 'Geschlecht',
        'male' => 'Männlich',
        'female' => 'Weiblich',
        'other' => 'Divers',
        'age' => 'Alter',
        'phone' => 'Telefon',
        'nationality' => 'Staatsangehörigkeit',
        'country' => 'Land',
        'city' => 'Stadt',
        'select' => 'Auswählen',
        'account_status' => 'Kontostatus',
        'active' => 'Aktiv',
        'passive' => 'Passiv',
        'update_profile' => 'Profil aktualisieren',
        'cancel' => 'Abbrechen',
        'validation' => [
            'first_name_required' => 'Vorname ist erforderlich (2–50 Zeichen)',
            'last_name_required' => 'Nachname ist erforderlich (2–50 Zeichen)',
            'gender_required' => 'Die Auswahl des Geschlechts ist erforderlich',
            'age_range' => 'Das Alter muss zwischen 1 und 149 liegen',
            'phone_required' => 'Geben Sie eine gültige Telefonnummer ein (7–20 Zeichen)',
            'nationality_required' => 'Die Auswahl der Staatsangehörigkeit ist erforderlich',
            'country_required' => 'Die Auswahl eines Landes ist erforderlich',
            'city_required' => 'Die Auswahl einer Stadt ist erforderlich'
        ]
    ],

    // Password Strength
    'password_strength' => [
        'very_weak' => 'Sehr schwach',
        'weak' => 'Schwach',
        'medium' => 'Mittel',
        'strong' => 'Stark',
        'very_strong' => 'Sehr stark'
    ],

    // Security
    'security' => [
        'title' => 'Sicherheitseinstellungen',
        'change_password' => 'Passwort ändern',
        'current_password' => 'Aktuelles Passwort',
        'new_password' => 'Neues Passwort',
        'confirm_password' => 'Neues Passwort bestätigen',
        'password_instructions' => 'Das Passwort muss mindestens 8 Zeichen lang sein und mindestens einen Großbuchstaben, einen Kleinbuchstaben, eine Ziffer sowie ein Sonderzeichen enthalten.',
        'password_success' => 'Benutzerpasswort wurde erfolgreich aktualisiert.',
        'password_error' => 'Fehler beim Ändern des Passworts.',
        'update' => 'Passwort aktualisieren',
    ],

    // Security Tab
    'security_tab' => [
        'account_security' => 'Kontosicherheit',
        'manage_security_settings' => 'Verwalten Sie hier die Sicherheitseinstellungen des Kontos',
        'username' => 'Benutzername',
        'email' => 'E-Mail',
        'user_group' => 'Benutzergruppe',
        'no_group' => 'Keine Gruppe',
        'registered_email' => 'Registrierte E-Mail',
        'auth_app' => 'Authentifizierungs-App (Nicht verwendet)',
        'google_auth' => 'Google-Authenticator-App (Nicht verwendet)',
        'another_email' => 'Alternative E-Mail (Nicht verwendet)',
        'email_verification' => 'E-Mail für Bestätigungslink (Nicht verwendet)',
        'sms_recovery' => 'SMS-Wiederherstellung (Nicht verwendet)',
        'phone_number' => 'Ihre Telefonnummer (Nicht verwendet)',
        'setup' => 'Einrichten',
        'password_change_info' => 'Geben Sie Ihr aktuelles und Ihr neues Passwort ein, um Ihr Passwort zu ändern.',
        'admin_password_change_info' => 'Geben Sie ein neues Passwort ein, um das Passwort des Benutzers zu aktualisieren.',
        'current_password' => 'Aktuelles Passwort',
        'new_password' => 'Neues Passwort',
        'confirm_password' => 'Neues Passwort bestätigen',
        'current_password_required' => 'Bitte geben Sie Ihr aktuelles Passwort ein.',
        'current_password_incorrect' => 'Ihr aktuelles Passwort ist falsch.',
        'password_requirements' => 'Das Passwort muss mindestens 8 Zeichen lang sein und mindestens einen Großbuchstaben, einen Kleinbuchstaben, eine Ziffer sowie ein Sonderzeichen enthalten.',
        'passwords_not_match' => 'Die Passwörter stimmen nicht überein.',
        'password_success' => 'Benutzerpasswort wurde erfolgreich aktualisiert.',
        'password_error' => 'Fehler beim Ändern des Passworts.',
        'change_password' => 'Passwort ändern',
        'save' => 'Speichern',
        'cancel' => 'Abbrechen'
    ],

    // Career
    'career' => [
        'title' => 'Karriereinformationen',
        'education_level' => 'Bildungsabschluss',
        'education_field' => 'Fachrichtung',
        'professional_skills' => 'Berufliche Fähigkeiten',
        'driving_license' => 'Führerschein',
        'native_language' => 'Muttersprache',
        'foreign_languages' => 'Fremdsprachen',
        'language' => 'Sprache',
        'level' => 'Niveau',
        'add_language' => 'Sprache hinzufügen',
        'save' => 'Informationen aktualisieren',
    ],

    // Career Tab
    'career_tab' => [
        'education_info' => 'Bildungsinformationen',
        'education_level' => 'Bildungsabschluss',
        'education_field' => 'Ausbildungsbereich',
        'select' => 'Auswählen',
        'other' => 'Sonstige',
        'other_field' => 'Anderer Beruf / Fachbereich',
        'professional_skills' => 'Berufliche Fähigkeiten',
        'professional_skills_hint' => 'Geben Sie Ihre beruflichen Fähigkeiten und Zertifizierungen ein',

        'language_driving' => 'Sprachen und Führerschein',
        'driving_license' => 'Führerschein',
        'no_license' => 'Keiner',
        'native_language' => 'Muttersprache',
        'foreign_languages' => 'Fremdsprachen',
        'language' => 'Sprache',
        'level' => 'Niveau',
        'add_language' => 'Sprache hinzufügen',

        'passport_info' => 'Reisepassinformationen',
        'has_passport' => 'Ich besitze einen Reisepass',
        'passport_type' => 'Reisepasstyp',

        'visa_info' => 'Visumsantragsinformationen',
        'application_status' => 'Antragsstatus',
        'appointment_date' => 'Termindatum',

        'residence_info' => 'Wohnsitzinformationen',
        'residence_city' => 'Wohnort',
        'other_foreign' => 'Sonstige (Ausland)',

        'update_info' => 'Informationen aktualisieren',

        'validation' => [
            'education_level_required' => 'Die Auswahl eines Bildungsabschlusses ist erforderlich',
            'residence_city_required' => 'Die Auswahl des Wohnorts ist erforderlich',
            'native_language_required' => 'Die Auswahl der Muttersprache ist erforderlich'
        ]
    ],
    // Access Control
    'access_denied' => 'Sie haben keine Berechtigung, auf diesen Bereich zuzugreifen',
    'edit_denied' => 'Sie haben keine Berechtigung, Benutzer zu bearbeiten',
    'permission_denied' => 'Sie haben keine Berechtigung, Benutzerberechtigungen zu verwalten',

    // Form messages
    'form' => [
        'error_title' => 'Formularfehler',
        'error_text' => 'Bitte überprüfen Sie die Formularfelder',
        'success_title' => 'Erfolg!',
        'success_text' => 'Benutzer erfolgreich erstellt',
        'error_title_general' => 'Fehler!',
        'error_text_general' => 'Beim Erstellen des Benutzers ist ein Fehler aufgetreten',
        'error_title_request' => 'Anfragefehler',
        'error_text_request' => 'Bei der Kommunikation mit dem Server ist ein Fehler aufgetreten',
        'button_ok' => 'OK',
    ],

    // Select2 fields
    'select2' => [
        'select_country' => 'Land auswählen',
        'select_country_first' => 'Zuerst Land auswählen',
        'select_city' => 'Stadt auswählen',
    ],

    // Validation Messages
    'validation' => [
        'firstName' => [
            'required' => 'Vorname ist erforderlich',
            'minLength' => 'Der Vorname muss mindestens 2 Zeichen lang sein',
            'maxLength' => 'Der Vorname darf maximal 50 Zeichen lang sein',
            'regex_match' => 'Der Vorname darf nur Buchstaben, Leerzeichen, Punkte, Apostrophe oder Bindestriche enthalten',
        ],
        'lastName' => [
            'required' => 'Nachname ist erforderlich',
            'minLength' => 'Der Nachname muss mindestens 2 Zeichen lang sein',
            'maxLength' => 'Der Nachname darf maximal 50 Zeichen lang sein',
            'regex_match' => 'Der Nachname darf nur Buchstaben, Leerzeichen, Punkte, Apostrophe oder Bindestriche enthalten',
        ],
        'email' => [
            'required' => 'E-Mail-Adresse ist erforderlich',
            'valid' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein',
            'maxLength' => 'Die E-Mail-Adresse darf maximal 254 Zeichen lang sein',
            'unique' => 'Diese E-Mail-Adresse wird bereits verwendet'
        ],
        'age' => [
            'required' => 'Alter ist erforderlich',
            'numeric' => 'Das Alter muss eine Zahl sein',
            'min' => 'Das Alter muss größer als 0 sein',
            'max' => 'Das Alter muss kleiner als 150 sein'
        ],
        'gender' => [
            'required' => 'Geschlecht ist erforderlich',
            'invalid' => 'Bitte wählen Sie ein gültiges Geschlecht aus'
        ],
        'phoneCountryCode' => [
            'required' => 'Ländervorwahl ist erforderlich',
            'invalid' => 'Bitte wählen Sie eine gültige Ländervorwahl aus'
        ],
        'phone' => [
            'required' => 'Telefonnummer ist erforderlich',
            'numeric' => 'Die Telefonnummer darf nur Ziffern, Leerzeichen, +, - oder Klammern enthalten',
            'minLength' => 'Die Telefonnummer muss mindestens 7 Zeichen lang sein',
            'maxLength' => 'Die Telefonnummer darf maximal 20 Zeichen lang sein'
        ],
        'groups' => [
            'invalid' => 'Eine oder mehrere ausgewählte Gruppen sind ungültig'
        ],
        'permissions' => [
            'invalid' => 'Eine oder mehrere ausgewählte Berechtigungen sind ungültig'
        ],
        'country' => ['invalid' => 'Bitte wählen Sie ein gültiges Land aus'],
        'city' => ['maxLength' => 'Die Stadt darf maximal 20 Zeichen lang sein'],
        'nationality' => ['maxLength' => 'Die Staatsangehörigkeit darf maximal 50 Zeichen lang sein'],
        'notes' => ['maxLength' => 'Administratornotizen dürfen maximal 5000 Zeichen lang sein'],
        'status' => ['invalid' => 'Ungültiger Kontostatuswert'],
        'image' => ['invalid' => 'Ungültiges Profilbild. Es sind nur JPG-, PNG- oder WEBP-Dateien bis 2 MB zulässig.'],
    ],
    'language' => [
        'level' => [
            'A1' => 'Anfänger (A1)',
            'A2' => 'Grundkenntnisse (A2)',
            'B1' => 'Mittelstufe (B1)',
            'B2' => 'Gute Mittelstufe (B2)',
            'C1' => 'Fortgeschritten (C1)',
            'C2' => 'Muttersprachliches Niveau (C2)',
        ],
    ],
    // Form Sections
    'location_info' => 'Standortinformationen',
    // Form Fields
    'last_name' => 'Nachname',
    'nationality' => 'Staatsangehörigkeit',
    'phone_country_code' => 'Ländervorwahl',
    // Form Help Text
    'select' => 'Auswählen',
    // Buttons
    'back' => 'Zurück',

    // Form Validation Messages (additional)
    'last_name_required' => 'Nachname ist erforderlich (2–50 Zeichen)',
    'gender_required' => 'Die Auswahl des Geschlechts ist erforderlich',
    'age_required' => 'Das Alter muss zwischen 1 und 149 liegen',
    'phone_required' => 'Geben Sie eine gültige Telefonnummer ein (7–20 Zeichen)',
    'nationality_required' => 'Die Auswahl der Staatsangehörigkeit ist erforderlich',
    'country_required' => 'Die Auswahl eines Landes ist erforderlich',
    'city_required' => 'Die Auswahl einer Stadt ist erforderlich',

    // Groups/Roles (Base Shield Core Groups)
    'groups' => [
        'superadmin' => [
            'title' => 'Super-Administrator',
            'description' => 'Vollständige Kontrolle über das gesamte System.'
        ],
        'admin' => [
            'title' => 'Administrator',
            'description' => 'Verantwortlich für die tägliche Systemverwaltung.'
        ],
        'developer' => [
            'title' => 'Entwickler',
            'description' => 'Systementwickler und Programmierer.'
        ],
        'user' => [
            'title' => 'Benutzer',
            'description' => 'Standard-Systembenutzer.'
        ],
        'beta' => [
            'title' => 'Beta-Benutzer',
            'description' => 'Zugriff auf Funktionen in der Beta-Phase.'
        ],
    ],

    // Camera Interface
    'camera' => [
        'take_photo' => 'Foto aufnehmen',
        'retake' => 'Erneut aufnehmen',
        'save' => 'Speichern und hochladen',
        'close' => 'Schließen'
    ],

    // Core Shield & UserMng permission names and descriptions
    // (All other modules resolve their own titles/descriptions via their own Config/Module.php & Config/Registrar.php)
    'permission_names' => [
        'admin.access' => [
            'title' => 'Zugriff auf Admin-Bereich',
            'description' => 'Berechtigung für den Zugriff auf das Administrationspanel.'
        ],
        'admin.settings' => [
            'title' => 'Systemeinstellungen',
            'description' => 'Berechtigung zur Verwaltung von Systemkonfigurationen und Einstellungen.'
        ],
        'users.manage-admins' => [
            'title' => 'Administratoren verwalten',
            'description' => 'Berechtigung zur Verwaltung anderer Administratorkonten.'
        ],
        'users.create' => [
            'title' => 'Standardbenutzer erstellen',
            'description' => 'Berechtigung zum Erstellen normaler Nicht-Admin-Benutzerkonten.'
        ],
        'users.edit' => [
            'title' => 'Standardbenutzer bearbeiten',
            'description' => 'Berechtigung zum Bearbeiten von Profilen normaler Benutzerkonten.'
        ],
        'users.delete' => [
            'title' => 'Standardbenutzer löschen',
            'description' => 'Berechtigung zum Löschen normaler Benutzerkonten.'
        ],
        'beta.access' => [
            'title' => 'Beta-Funktionen',
            'description' => 'Berechtigung für den Zugriff auf experimentelle Funktionen in der Entwicklung.'
        ],
        'usermng.access' => [
            'title' => 'Zugriff auf Benutzerverwaltung',
            'description' => 'Berechtigung zum Anzeigen der Benutzerverwaltungsliste.'
        ],
        'usermng.view' => [
            'title' => 'Benutzerdetails einsehen',
            'description' => 'Berechtigung zum schreibgeschützten Einsehen von Benutzerprofil- und Sicherheitsdetails.'
        ],
        'usermng.action' => [
            'title' => 'Aktionen der Benutzerverwaltung',
            'description' => 'Berechtigung zum Erstellen, Bearbeiten, Status-Umschalten und Löschen von Benutzern.'
        ],
    ],

    // Controller & API Messages
    'user_not_found'          => 'Benutzer nicht gefunden.',
    'status_update_success'   => 'Benutzerstatus wurde erfolgreich aktualisiert.',
    'status_update_error'     => 'Benutzerstatus konnte nicht aktualisiert werden.',
    'notes_saved_success'     => 'Administratornotizen wurden erfolgreich gespeichert.',
    'invalid_request'         => 'Ungültige Anfragemethode.',
    'no_file_uploaded'        => 'Keine Datei hochgeladen.',
    'image_updated_success'   => 'Profilbild wurde erfolgreich aktualisiert.',
    'country_code_required'   => 'Kein Ländercode angegeben.',
    'password_user_id_req'    => 'Benutzer-ID ist erforderlich.',
    'password_user_id_int'    => 'Ungültige Benutzer-ID.',
    'password_new_req'        => 'Ein neues Passwort ist erforderlich.',
    'password_min_length'     => 'Das neue Passwort muss mindestens 8 Zeichen lang sein.',
    'password_max_length'     => 'Das neue Passwort überschreitet die maximal zulässige Länge.',
    'password_confirm_req'    => 'Die Passwortbestätigung ist erforderlich.',
    'gender_male'             => 'Männlich',
    'gender_female'           => 'Weiblich',
    'login_success'                => 'Anmeldung erfolgreich!',
    'invalid_email_or_password'    => 'Ungültige E-Mail-Adresse oder falsches Passwort',
    'logout_success'               => 'Erfolgreich abgemeldet.',
    'invalid_username_or_password' => 'Ungültiger Benutzername oder falsches Passwort',

    'manifest' => [
        'title'       => 'Benutzerverwaltung',
        'description' => 'Auf CodeIgniter Shield basierende Verwaltung von Systembenutzerkonten, Statuskontrolle, Benutzererstellung/-bearbeitung und Sicherheitsvorgängen.',
        'menu_header' => 'Systemverwaltung',
        'menu_item'   => 'Benutzerverwaltung',
        'cat_label'   => 'Benutzerverwaltung',
    ],
    'registrar' => [
        'usermng_access' => 'Kann auf die Liste der Benutzerverwaltung zugreifen',
        'usermng_view'   => 'Kann Benutzerdetails einsehen',
        'usermng_action' => 'Kann Benutzer erstellen, bearbeiten, den Status umschalten und löschen',
    ],

    'auth_page' => [
        'login_subtitle'       => 'Bitte geben Sie Ihre Zugangsdaten ein, um sich bei Ihrem Konto anzumelden.',
        'google_login'         => 'Mit Google anmelden',
        'google_register'      => 'Mit Google registrieren',
        'or_with_email'        => 'oder mit E-Mail',
        'email_placeholder'    => 'name@domain.de',
        'username_placeholder' => 'max.mustermann',
        'register_subtitle'    => 'Erstellen Sie jetzt Ihr Konto, um der Plattform {0} beizutreten.',
        'forgot_title'         => 'Passwort vergessen',
        'forgot_heading'       => 'Passwort vergessen?',
        'forgot_subtitle'      => 'Geben Sie die mit Ihrem Konto verknüpfte E-Mail-Adresse ein, und wir senden Ihnen einen sicheren Direkt-Anmeldelink.',
        'send_magic_link'      => 'Anmeldelink senden',
        'spam_notice'          => "Falls die E-Mail innerhalb weniger Minuten nicht in Ihrem Posteingang eintrifft, prüfen Sie bitte Ihren 'Spam / Junk'-Ordner.",
        'twofa_subtitle'       => 'Zu Ihrer Sicherheit senden wir einen einmaligen 6-stelligen Bestätigungscode an Ihre registrierte E-Mail-Adresse.',
        'twofa_verify_sub'     => 'Bitte geben Sie unten den 6-stelligen Sicherheitscode ein, der an Ihre E-Mail-Adresse gesendet wurde.',
        'activate_subtitle'    => 'Bitte geben Sie den 6-stelligen Aktivierungscode ein, der an Ihre E-Mail-Adresse gesendet wurde, um Ihr Konto zu aktivieren.',
        'code_label'           => '6-stelliger Bestätigungscode',
        'all_rights_reserved'  => 'Alle Rechte vorbehalten.',
        'switch_to_en'         => 'Zu Englisch wechseln',
        'switch_to_tr'         => 'Zu Türkisch wechseln',
    ],

    // UI & Audit Trail Keys
    'password_reset_by_admin'     => '******** (Vom Administrator zurückgesetzt)',
    'user_can_login'              => 'Benutzer kann sich am System anmelden',
    'user_account_passive'        => 'Benutzerkonto ist inaktiv',
    'user_account_active'         => 'Benutzerkonto aktiv',
    'user_account_passive_label'  => 'Benutzerkonto inaktiv',
    'export_csv_excel'            => 'CSV / Excel herunterladen',
    'csv_excel'                   => 'CSV / Excel',
    'total_prefix'                => 'Gesamt',
    'records_from'                => 'Einträge, angezeigt werden',
    'showing_sfx'                 => 'Einträge.',
    'first_page'                  => 'Erste Seite',
    'prev_page'                   => 'Vorherige Seite',
    'next_page'                   => 'Nächste Seite',
    'last_page'                   => 'Letzte Seite',
    'upload_image'                => 'Bild hochladen',
    'image_format_hint'           => 'JPG-, PNG-, WEBP-Format (Max.: 2 MB)',
    'phone_number'                => 'Telefonnummer',
    'code_short'                  => 'Vorw.',
    'save_tab_info_sfx'           => 'Informationen speichern',
    'tab_saved_sfx'               => 'erfolgreich gespeichert.',
    'admin_notes_hint'            => 'Hier können Sie private administrative Notizen zu diesem Benutzer speichern.',
    'admin_notes_label'           => 'Administratornotizen',
    'admin_notes_placeholder'     => 'Notizen zum Benutzer eingeben...',
    'save_notes_btn'              => 'Notizen speichern',
    'username_readonly'           => 'Benutzername (Schreibgeschützt)',
    'registered_email_readonly'   => 'Registrierte E-Mail (Schreibgeschützt)',
    'no_email_address'            => 'Keine E-Mail-Adresse',
    'min_6_chars_placeholder'     => 'Mindestens 8 Zeichen',
    'repeat_password_placeholder' => 'Passwort wiederholen',
    'audit_trail_title'           => 'Benutzer- & Profil-Aktivitätsverlauf (Audit-Trail)',
    'audit_trail_subtitle'        => 'Letzte Änderungen an diesem Benutzerkonto und Profil',
    'audit_action_sfx'            => 'Aktionen',
    'audit_empty'                 => 'Noch kein Aktivitätsverlauf aufgezeichnet.',
    'system_actor'                => 'System',
    'shield_groups_heading'       => 'Benutzer-Rollengruppen (Shield-Gruppen)',
    'active_permissions_sfx'      => 'Aktive Berechtigungen',
    'module_categories_heading'   => 'Modulkategorien',
    'permissions_sfx'             => 'Berechtigungen',
    'toggle_all_category'         => 'Alle auswählen / abwählen',
    'inherited_prefix'            => 'Geerbt',
    'direct_badge'                => 'Direkt',
    'update_roles_and_perms_btn'  => 'Rollen & Berechtigungen aktualisieren',
    'direct_perms_sfx'            => 'Direktber.',
    'direct_perms_tooltip'          => 'Direkt zugewiesene Sonderberechtigungen (zum Bearbeiten klicken):',
    'direct_perms_readonly_tooltip' => 'Direkt zugewiesene Sonderberechtigungen:',
    'filter_direct_perms_only'    => 'Nur mit Direktberechtigungen',
    'direct_perms_category_title' => 'Direkte Berechtigungen',
    'direct_perms_category_hint'  => 'Außerhalb von Rollengruppen direkt diesem Benutzer zugewiesene Sonderberechtigungen.',
    'direct_perms_empty'          => 'Diesem Benutzer sind keine direkten Sonderberechtigungen zugewiesen. Sie können direkte Berechtigungen links über die Modulkategorien vergeben.',
    'you_badge'                   => 'Sie',
    'self_status_locked_hint'     => 'Sie können Ihr eigenes Konto nicht deaktivieren',
    'self_delete_locked_hint'     => 'Sie können Ihr eigenes Konto nicht löschen',
    'protected_account_hint'      => 'Unzureichende Berechtigungsstufe zur Verwaltung dieses Kontos',
    'quick_permissions_hint'      => 'Rollen und Berechtigungen bearbeiten',
    'kpi_total_users'             => 'Benutzer gesamt',
    'kpi_active_users'            => 'Aktive Konten',
    'kpi_inactive_users'          => 'Inaktive Konten',
    'kpi_direct_perm_users'       => 'Mit Direktberechtigungen',
    'last_active_col'             => 'Zuletzt aktiv',
    'never_active'                => 'Noch nie angemeldet',
    'unsaved_perms_warning'       => 'Sie haben ungespeicherte Rollen- oder Berechtigungsänderungen.',
    'min_8_chars_placeholder'     => 'Mindestens 8 Zeichen (Groß/Klein, Ziffer, Sonderzeichen)',
    'show_password'               => 'Passwort anzeigen',
    'hide_password'               => 'Passwort verbergen',
    'generate_password_btn'       => 'Sicheres Passwort generieren',
    'copy_password_btn'           => 'Passwort kopieren',
    'password_copied'             => 'Kopiert!',
    'selected_file_prefix'        => 'Ausgewählte Datei:',
    'readonly_badge'              => 'Schreibgeschützte Ansicht',
    'readonly_notice'             => 'Sie betrachten dieses Benutzerkonto im schreibgeschützten Modus. Sie haben keine Berechtigung, Änderungen vorzunehmen.',
    'view_user_details'           => 'Benutzerdetails',
    'view_only_hint'              => 'Benutzerdetails anzeigen (schreibgeschützt)',
    'optimistic_conflict'         => 'Dieser Benutzerdatensatz wurde in einer anderen Sitzung geändert. Die aktuellsten Daten wurden geladen; bitte überprüfen Sie diese und versuchen Sie es erneut.',
    'image_size_exceeded'           => 'Das ausgewählte Bild überschreitet das Größenlimit von 2 MB.',
    'email_filter_placeholder'      => 'E-Mail suchen...',
    'username_invalid_chars'        => 'Der Benutzername darf nur Buchstaben, Ziffern und Punkte (.) enthalten.',
    'username_taken'                => 'Dieser Benutzername ist bereits vergeben.',
    'perm_panel'                  => [
        'group_sfx'                 => 'Gruppen',
        'permission_sfx'            => 'Ber.',
        'category_sfx'              => 'Kategorien',
        'selected_sfx'              => 'Aktiv',
        'search_group_placeholder'  => 'Rollengruppe suchen...',
        'search_perm_placeholder'   => 'Berechtigungsschlüssel oder Beschreibung suchen...',
        'permission_matrix_heading' => 'Matrix für direkte Sonderberechtigungen',
        'module_permissions_sfx'    => 'Modulberechtigungen',
        'manifest_permissions_hint' => 'Weisen Sie diesem Benutzer direkte Sonderberechtigungen unabhängig von der Rollengruppenvererbung zu.',
        'select_all'                => 'Alle auswählen',
        'clear_all'                 => 'Alle leeren',
        'select_all_in_category'    => 'Kategorie auswählen',
        'deselect_all_in_category'  => 'Kategorie abwählen',
        'saving'                    => 'Wird gespeichert...',
        'reset_changes_btn'         => 'Änderungen verwerfen',
    ],
    // Google OAuth 2.0 sign-in & consent-verified registration
    'google_auth' => [
        'continue_with_google'      => 'Weiter mit Google',
        'or_divider'                => 'oder',
        'complete_title'            => 'Registrierung mit Google abschließen',
        'complete_subtitle'         => 'Wählen Sie einen Benutzernamen und akzeptieren Sie die rechtlichen Bedingungen, um Ihr Konto zu erstellen.',
        'verified_email_label'      => 'Bestätigte Google-E-Mail',
        'verified_email_hint'       => 'Von Google als bestätigt übermittelt und kann während der Registrierung nicht geändert werden.',
        'username_label'            => 'Benutzername',
        'username_hint'             => '3–30 Zeichen; es sind nur Buchstaben, Ziffern und Punkte (.) zulässig.',
        'complete_submit'           => 'Registrierung abschließen & anmelden',
        'cancel_back'               => 'Zurück zur Anmeldung',
        'disabled_or_unconfigured'  => 'Die Anmeldung mit Google ist derzeit deaktiviert oder auf dem Server nicht konfiguriert.',
        'registration_disabled'     => 'Neuregistrierungen sind derzeit geschlossen. Nur bestehende Konten können sich anmelden.',
        'cancelled'                 => 'Die Anmeldung mit Google wurde abgebrochen.',
        'invalid_state'             => 'Die Sicherheitsstatusprüfung von Google ist fehlgeschlagen oder abgelaufen. Bitte versuchen Sie es erneut.',
        'oauth_error'               => 'Die Authentifizierung mit Google konnte nicht abgeschlossen werden. Bitte versuchen Sie es später erneut.',
        'unverified_email'          => 'Von Ihrem Google-Konto konnte keine bestätigte E-Mail-Adresse abgerufen werden.',
        'session_expired'           => 'Ihre Google-Registrierungssitzung ist abgelaufen. Bitte fahren Sie erneut mit Google fort.',
        'account_inactive'          => 'Dieses Konto ist inaktiv oder gesperrt und kann sich nicht anmelden.',
        'link_conflict'             => 'Dieses Google-Konto ist bereits mit einem anderen Benutzer verknüpft.',
        'create_failed'             => 'Beim Erstellen Ihres Kontos ist ein unerwarteter Fehler aufgetreten. Bitte versuchen Sie es erneut.',
        'login_success'             => 'Erfolgreich mit Ihrem Google-Konto angemeldet.',
        'register_success'          => 'Ihr Konto wurde erstellt und mit Google angemeldet.',
    ],
    // Fallback username shown in the audit history for entries without a user
    'audit_system_user' => 'System',
];
