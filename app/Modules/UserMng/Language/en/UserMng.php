<?php

declare(strict_types=1);

/**
 * UserMng Module — User Account & Security Management Language File (English - en)
 *
 * Shared by `lang('UserMng.xxx')` (PHP / HTML) and `useI18n().t('UserMng.xxx')` (Vue 3 SPA).
 */
return [
    // Page Titles
    'module_name' => 'User Management',
    'module_title' => 'User Management',
    'title' => 'User Management',
    'list_title' => 'User List',
    'permission_title' => 'User Permissions',
    'basic_info_title' => 'Basic Information',
    'account_settings' => 'Account Settings',
    'user_group' => 'User Group',
    'account_info' => 'Account Information',
    'personal_info' => 'Personal Information',

    // Actions
    'new_user' => 'New User',
    'new_group' => 'Add New Group',
    'edit_user' => 'Edit User',
    'delete_user' => 'Delete User',
    'manage_permissions' => 'Manage Permissions',

    // Table Headers
    'id' => 'ID',
    'username' => 'Username',
    'name' => 'Name',
    'lastName' => 'Last Name',
    'password' => 'Password',
    'password_confirm' => 'Confirm Password',
    'email' => 'Email',
    'phone' => 'Phone',
    'age' => 'Age',
    'gender' => 'Gender',
    'country' => 'Country',
    'city' => 'City',
    'status' => 'Status',
    'actions' => 'Actions',
    'name_surname' => 'Name Surname',
    'email_phone' => 'Email / Phone',
    'education_job' => 'Education / Profession',
    'age_gender' => 'Age / Gender',
    'country_city' => 'Country / City',
    'showing_records' => 'Total {0}, showing {1} records',
    'all' => 'All',
    'search' => 'Search',
    'reset' => 'Reset',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'profession' => 'Profession',
    'license' => 'License',
    'lang_filter' => 'Language',
    'phone_label' => 'Phone',
    'email_label' => 'Email',
    'age_label' => 'Age',
    'name_label' => 'Name',
    'education' => 'Education',
    // Status Labels
    'active' => 'Active',
    'inactive' => 'Inactive',

    // Messages
    'delete_confirm' => 'Are you sure you want to delete this user?',
    'delete_success' => 'User was successfully deleted',
    'delete_error' => 'Error deleting user',
    'confirm_title' => 'Are you sure?',
    'confirm_text' => 'This user will be permanently deleted!',
    'yes_delete' => 'Yes, delete it!',
    'deleted' => 'Deleted!',
    'deleted_message' => 'User has been deleted.',
    'error' => 'Error!',
    'error_message' => 'Something went wrong',
    'delete_denied' => 'You do not have permission to delete users',
    'profile_not_found' => 'User profile not found',
    'profile_update_success' => 'User profile was successfully updated',
    'profile_update_error' => 'Error updating user profile: {0}',
    'image_upload_failed' => 'Failed to upload profile photo.',
    'email_not_specified' => 'Email Not Specified',
    'update_profile_btn' => 'Update Profile Info',
    'form_validation_error' => 'Please check all form fields',
    'ok' => 'OK',
    'ajax_error' => 'An error occurred while updating the user',

    // IziToast Messages
    'izitoast' => [
        'success' => 'Success',
        'addsuccess' => 'Record Created Successfully',
        'editsuccess' => 'Record Updated Successfully',
        'deletesuccess' => 'Record Deleted Successfully',
        'error' => 'Error Occurred',
        'norecord' => 'Record Not Found',
        'validation' => 'Validation Error',
        'no_access' => 'Access Denied'
    ],

    // Add module messages
    'addmodul' => [
        'create_success' => 'User was successfully created',
        'create_error' => 'Error creating user',
        'create_denied' => 'You do not have permission to create users',
        'user_creation_failed' => 'Failed to create user account',
        'add_title' => 'Add New User',
        'create_user' => 'Create User',
        'username' => 'Username',
        'username_required' => 'Username required (3-30 characters)',
        'username_placeholder' => 'johndoe123',
        'email' => 'Email',
        'email_required_valid' => 'A valid email address is required',
        'email_placeholder' => 'example@email.com',
        'password' => 'Password',
        'password_required' => 'Password must be at least 8 characters',
        'password_placeholder' => 'Enter a strong password',
        'password_confirm' => 'Confirm Password',
        'password_confirm_required' => 'Password confirmation is required',
        'password_confirm_matches' => 'Passwords do not match',
        'password_confirm_placeholder' => 'Repeat your password',
        'first_name' => 'First Name',
        'first_name_required' => 'First name is required (2-50 characters)',
        'account_info' => 'Account Information',
        'personal_info' => 'Personal Information',
        'account_settings' => 'Account Settings',
        'user_active' => 'User Active',
        'user_active_help' => 'When checked, the user will be able to log in.',
        'user_group' => 'User Group',
        'select_group' => 'Select Group (Optional)',
        'user_group_help' => 'Select a user group to assign permissions.',
        'back' => 'Go Back',
        'clear' => 'Clear',
    ],

    'permission_update_success' => 'Permissions were successfully updated',
    'permission_update_error' => 'Error updating permissions',
    'no_users_found' => 'No users found',

    // Search
    'search_placeholder' => 'Search users...',
    'reset_search' => 'Reset Search',

    // Permissions
    'groups_section' => 'User Groups',
    'permissions_section' => 'Direct Permissions',
    'update_permissions' => 'Update Permissions',
    'cancel' => 'Cancel',
    'yetkiler' => 'Permissions',
    'notes_coming_soon' => 'Notes coming soon.',
    'permissions_list' => [
        'select_groups' => 'Select the groups this user belongs to',
        'assign_direct' => 'Assign direct permissions to this user',
        'show_all' => 'Show All',
        'search' => 'Search permissions...',
    ],

    // Tabs
    'tab' => [
        'profile' => 'Profile',
        'career' => 'Career',
        'notes' => 'Notes',
        'security' => 'Security',
        'permissions' => 'Permissions',
    ],

    // Profile Edit
    'profile' => [
        'title' => 'Profile Information',
        'basic_info' => 'Basic Information',
        'contact_info' => 'Contact Information',
        'address_info' => 'Address Information',
        'personal_info' => 'Personal Information',
        'save' => 'Save Changes',
        'update_success' => 'Profile updated successfully',
        'update_error' => 'Error updating profile',
    ],

    // Profile Image
    'profile_image' => [
        'title' => 'Profile Picture',
        'change_from' => 'Change your profile picture from',
        'max_size' => 'Max size: 2MB',
        'take_photo' => 'Take Photo',
        'new_image' => 'New Image'
    ],
    // Profile Edit Tab
    'edit_profile' => [
        'profile_picture' => 'Profile Picture',
        'upload' => 'Upload',
        'camera' => 'Camera',
        'allowed_formats' => 'Allowed formats: JPG, JPEG, PNG, WEBP. Max: 2MB',
        'first_name' => 'First Name',
        'last_name' => 'Last Name',
        'gender' => 'Gender',
        'male' => 'Male',
        'female' => 'Female',
        'other' => 'Other',
        'age' => 'Age',
        'phone' => 'Phone',
        'nationality' => 'Nationality',
        'country' => 'Country',
        'city' => 'City',
        'select' => 'Select',
        'account_status' => 'Account Status',
        'active' => 'Active',
        'passive' => 'Passive',
        'update_profile' => 'Update Profile',
        'cancel' => 'Cancel',
        'validation' => [
            'first_name_required' => 'First name is required (2-50 characters)',
            'last_name_required' => 'Last name is required (2-50 characters)',
            'gender_required' => 'Gender selection is required',
            'age_range' => 'Age must be between 1-149',
            'phone_required' => 'Enter a valid phone number (7-20 characters)',
            'nationality_required' => 'Nationality selection is required',
            'country_required' => 'Country selection is required',
            'city_required' => 'City selection is required'
        ]
    ],

    // Password Strength
    'password_strength' => [
        'very_weak' => 'Very Weak',
        'weak' => 'Weak',
        'medium' => 'Medium',
        'strong' => 'Strong',
        'very_strong' => 'Very Strong'
    ],

    // Security
    'security' => [
        'title' => 'Security Settings',
        'change_password' => 'Change Password',
        'current_password' => 'Current Password',
        'new_password' => 'New Password',
        'confirm_password' => 'Confirm New Password',
        'password_instructions' => 'Password must be at least 8 characters long with at least one uppercase letter, one lowercase letter, one number and one special character.',
        'password_success' => 'User password updated successfully.',
        'password_error' => 'Error changing password.',
        'update' => 'Update Password',
    ],

    // Security Tab
    'security_tab' => [
        'account_security' => 'Account Security',
        'manage_security_settings' => 'Manage your account security settings from here',
        'username' => 'Username',
        'email' => 'Email',
        'user_group' => 'User Group',
        'no_group' => 'No Group',
        'registered_email' => 'Registered Email',
        'auth_app' => 'Authentication App (Not Used)',
        'google_auth' => 'Google auth app (Not Used)',
        'another_email' => 'Another E-mail (Not Used)',
        'email_verification' => 'E-mail to send verification link (Not Used)',
        'sms_recovery' => 'SMS Recovery (Not Used)',
        'phone_number' => 'Your phone number or something (Not Used)',
        'setup' => 'Setup',
        'password_change_info' => 'Enter your current password and new password to change your password.',
        'admin_password_change_info' => 'Enter a new password to update the user\'s password.',
        'current_password' => 'Current Password',
        'new_password' => 'New Password',
        'confirm_password' => 'Confirm New Password',
        'current_password_required' => 'Please enter your current password.',
        'current_password_incorrect' => 'Your current password is incorrect.',
        'password_requirements' => 'Password must be at least 8 characters long with at least one uppercase letter, one lowercase letter, one number and one special character.',
        'passwords_not_match' => 'Passwords do not match.',
        'password_success' => 'User password updated successfully.',
        'password_error' => 'Error changing password.',
        'change_password' => 'Change Password',
        'save' => 'Save',
        'cancel' => 'Cancel'
    ],

    // Career
    'career' => [
        'title' => 'Career Information',
        'education_level' => 'Education Level',
        'education_field' => 'Field of Study',
        'professional_skills' => 'Professional Skills',
        'driving_license' => 'Driving License',
        'native_language' => 'Native Language',
        'foreign_languages' => 'Foreign Languages',
        'language' => 'Language',
        'level' => 'Level',
        'add_language' => 'Add Language',
        'save' => 'Update Information',
    ],

    // Career Tab
    'career_tab' => [
        'education_info' => 'Education Information',
        'education_level' => 'Education Level',
        'education_field' => 'Education Field',
        'select' => 'Select',
        'other' => 'Other',
        'other_field' => 'Other Profession/Field',
        'professional_skills' => 'Professional Skills',
        'professional_skills_hint' => 'Enter your professional skills and certifications',

        'language_driving' => 'Language and Driving License',
        'driving_license' => 'Driving License',
        'no_license' => 'None',
        'native_language' => 'Native Language',
        'foreign_languages' => 'Foreign Languages',
        'language' => 'Language',
        'level' => 'Level',
        'add_language' => 'Add Language',

        'passport_info' => 'Passport Information',
        'has_passport' => 'I have a passport',
        'passport_type' => 'Passport Type',

        'visa_info' => 'Visa Application Information',
        'application_status' => 'Application Status',
        'appointment_date' => 'Appointment Date',

        'residence_info' => 'Residence Information',
        'residence_city' => 'City of Residence',
        'other_foreign' => 'Other (Foreign)',

        'update_info' => 'Update Information',

        'validation' => [
            'education_level_required' => 'Education level selection is required',
            'residence_city_required' => 'City of residence selection is required',
            'native_language_required' => 'Native language selection is required'
        ]
    ],
    // Access Control
    'access_denied' => 'You do not have permission to access this area',
    'edit_denied' => 'You do not have permission to edit users',
    'permission_denied' => 'You do not have permission to manage user permissions',

    // Form messages
    'form' => [
        'error_title' => 'Form Error',
        'error_text' => 'Please check the form fields',
        'success_title' => 'Success!',
        'success_text' => 'User successfully created',
        'error_title_general' => 'Error!',
        'error_text_general' => 'An error occurred while creating user',
        'error_title_request' => 'Request Error',
        'error_text_request' => 'An error occurred during communication with the server',
        'button_ok' => 'OK',
    ],

    // Select2 fields
    'select2' => [
        'select_country' => 'Select country',
        'select_country_first' => 'Select country first',
        'select_city' => 'Select city',
    ],

    // Validation Messages
    'validation' => [
        'firstName' => [
            'required' => 'First name is required',
            'minLength' => 'First name must be at least 2 characters long',
            'maxLength' => 'First name cannot exceed 50 characters',
            'regex_match' => 'First name may only contain letters, spaces, dots, apostrophes, or hyphens',
        ],
        'lastName' => [
            'required' => 'Last name is required',
            'minLength' => 'Last name must be at least 2 characters long',
            'maxLength' => 'Last name cannot exceed 50 characters',
            'regex_match' => 'Last name may only contain letters, spaces, dots, apostrophes, or hyphens',
        ],
        'email' => [
            'required' => 'Email address is required',
            'valid' => 'Please enter a valid email address',
            'maxLength' => 'Email address cannot exceed 254 characters',
            'unique' => 'This email address is already in use'
        ],
        'age' => [
            'required' => 'Age is required',
            'numeric' => 'Age must be a number',
            'min' => 'Age must be greater than 0',
            'max' => 'Age must be less than 150'
        ],
        'gender' => [
            'required' => 'Gender is required',
            'invalid' => 'Please select a valid gender'
        ],
        'phoneCountryCode' => [
            'required' => 'Country code is required',
            'invalid' => 'Please select a valid country code'
        ],
        'phone' => [
            'required' => 'Phone number is required',
            'numeric' => 'Phone number may only contain digits, spaces, +, -, or parentheses',
            'minLength' => 'Phone number must be at least 7 characters',
            'maxLength' => 'Phone number cannot exceed 20 characters'
        ],
        'groups' => [
            'invalid' => 'One or more selected groups are invalid'
        ],
        'permissions' => [
            'invalid' => 'One or more selected permissions are invalid'
        ],
        'country' => ['invalid' => 'Please select a valid country'],
        'city' => ['maxLength' => 'City cannot exceed 20 characters'],
        'nationality' => ['maxLength' => 'Nationality cannot exceed 50 characters'],
        'notes' => ['maxLength' => 'Admin notes cannot exceed 5000 characters'],
        'status' => ['invalid' => 'Invalid account status value'],
        'image' => ['invalid' => 'Invalid profile image. Only JPG, PNG, or WEBP files up to 2 MB are allowed.'],
    ],
    'language' => [
        'level' => [
            'A1' => 'Starter',
            'A2' => 'Basic',
            'B1' => 'Intermediate',
            'B2' => 'Upper Intermediate',
            'C1' => 'Advanced',
            'C2' => 'Expert',
        ],
    ],
    // Form Sections
    'location_info' => 'Location Information',
    // Form Fields
    'last_name' => 'Last Name',
    'nationality' => 'Nationality',
    'phone_country_code' => 'Country Code',
    // Form Help Text
    'select' => 'Select',
    // Buttons
    'back' => 'Go Back',

    // Form Validation Messages (additional)
    'last_name_required' => 'Last name is required (2-50 characters)',
    'gender_required' => 'Gender selection is required',
    'age_required' => 'Age must be between 1-149',
    'phone_required' => 'Enter a valid phone number (7-20 characters)',
    'nationality_required' => 'Nationality selection is required',
    'country_required' => 'Country selection is required',
    'city_required' => 'City selection is required',

    // Groups/Roles (Base Shield Core Groups)
    'groups' => [
        'superadmin' => [
            'title' => 'Super Admin',
            'description' => 'Complete control of the system.'
        ],
        'admin' => [
            'title' => 'Admin',
            'description' => 'Day-to-day administrators of the system.'
        ],
        'developer' => [
            'title' => 'Developer',
            'description' => 'System developers and programmers.'
        ],
        'user' => [
            'title' => 'User',
            'description' => 'Standard system users.'
        ],
        'beta' => [
            'title' => 'Beta User',
            'description' => 'Access to beta-stage features.'
        ],
    ],

    // Camera Interface
    'camera' => [
        'take_photo' => 'Take Photo',
        'retake' => 'Retake',
        'save' => 'Save and Upload',
        'close' => 'Close'
    ],

    // Core Shield & UserMng permission names and descriptions
    // (All other modules resolve their own titles/descriptions via their own Config/Module.php & Config/Registrar.php)
    'permission_names' => [
        'admin.access' => [
            'title' => 'Admin Area Access',
            'description' => 'Permission to access the admin panel.'
        ],
        'admin.settings' => [
            'title' => 'System Settings',
            'description' => 'Permission to manage system configurations and settings.'
        ],
        'users.manage-admins' => [
            'title' => 'Manage Administrators',
            'description' => 'Permission to manage other admin accounts.'
        ],
        'users.create' => [
            'title' => 'Create Standard User',
            'description' => 'Permission to create standard non-admin user accounts.'
        ],
        'users.edit' => [
            'title' => 'Edit Standard User',
            'description' => 'Permission to edit standard user account profiles.'
        ],
        'users.delete' => [
            'title' => 'Delete Standard User',
            'description' => 'Permission to delete standard user accounts.'
        ],
        'beta.access' => [
            'title' => 'Beta Features',
            'description' => 'Permission to access experimental features under development.'
        ],
        'usermng.access' => [
            'title' => 'User Management Access',
            'description' => 'Permission to view the user management list.'
        ],
        'usermng.view' => [
            'title' => 'User Details View',
            'description' => 'Permission to inspect user profile and security details in read-only mode.'
        ],
        'usermng.action' => [
            'title' => 'User Management Actions',
            'description' => 'Permission to create, edit, toggle status, and delete users.'
        ],
    ],

    // Controller & API Messages
    'user_not_found'          => 'User not found.',
    'status_update_success'   => 'User status updated successfully.',
    'status_update_error'     => 'Failed to update user status.',
    'notes_saved_success'     => 'Admin notes saved successfully.',
    'invalid_request'         => 'Invalid request method.',
    'no_file_uploaded'        => 'No file uploaded.',
    'image_updated_success'   => 'Profile image updated successfully.',
    'country_code_required'   => 'No country code provided.',
    'password_user_id_req'    => 'User ID is required.',
    'password_user_id_int'    => 'Invalid User ID.',
    'password_new_req'        => 'New password is required.',
    'password_min_length'     => 'New password must be at least 8 characters.',
    'password_max_length'     => 'New password exceeds the maximum allowed length.',
    'password_confirm_req'    => 'Password confirmation is required.',
    'gender_male'             => 'Male',
    'gender_female'           => 'Female',
    'login_success'                => 'Login successful!',
    'invalid_email_or_password'    => 'Invalid email or password',
    'logout_success'               => 'Logged out successfully.',
    'invalid_username_or_password' => 'Invalid username or password',

    'manifest' => [
        'title'       => 'User Management',
        'description' => 'CodeIgniter Shield-based system user accounts, status control, user creation/editing, and security operations management.',
        'menu_header' => 'System Management',
        'menu_item'   => 'User Management',
        'cat_label'   => 'User Management',
    ],
    'registrar' => [
        'usermng_access' => 'Can access user management list',
        'usermng_view'   => 'Can view user details',
        'usermng_action' => 'Can create, edit, toggle status, and delete users',
    ],

    'auth_page' => [
        'login_subtitle'       => 'Please enter your credentials to sign in to your account.',
        'google_login'         => 'Sign in with Google',
        'google_register'      => 'Sign up with Google',
        'or_with_email'        => 'or with email',
        'email_placeholder'    => 'name@domain.com',
        'username_placeholder' => 'john.doe',
        'register_subtitle'    => 'Create your account now to join the {0} platform.',
        'forgot_title'         => 'Forgot Password',
        'forgot_heading'       => 'Forgot Your Password?',
        'forgot_subtitle'      => 'Enter the email address associated with your account and we will send you a secure one-click sign-in link.',
        'send_magic_link'      => 'Send Sign-In Link',
        'spam_notice'          => "If the email does not arrive in your inbox within a few minutes, please check your 'Spam / Junk' folder.",
        'twofa_subtitle'       => 'For your security, we will send a one-time 6-digit verification code to your registered email address.',
        'twofa_verify_sub'     => 'Please enter the 6-digit security code sent to your email address below.',
        'activate_subtitle'    => 'Please enter the 6-digit activation code sent to your email address to activate your account.',
        'code_label'           => '6-Digit Verification Code',
        'all_rights_reserved'  => 'All rights reserved.',
        'switch_to_en'         => 'Switch to English',
        'switch_to_tr'         => 'Switch to Turkish',
    ],

    // UI & Audit Trail Keys
    'password_reset_by_admin'     => '******** (Reset by administrator)',
    'user_can_login'              => 'User can sign in to the system',
    'user_account_passive'        => 'User account is inactive',
    'user_account_active'         => 'User Account Active',
    'user_account_passive_label'  => 'User Account Inactive',
    'export_csv_excel'            => 'Download CSV / Excel',
    'csv_excel'                   => 'CSV / Excel',
    'total_prefix'                => 'Total',
    'records_from'                => 'records, showing',
    'showing_sfx'                 => 'items.',
    'first_page'                  => 'First Page',
    'prev_page'                   => 'Previous Page',
    'next_page'                   => 'Next Page',
    'last_page'                   => 'Last Page',
    'upload_image'                => 'Upload Image',
    'image_format_hint'           => 'JPG, PNG, WEBP format (Max: 2MB)',
    'phone_number'                => 'Phone Number',
    'code_short'                  => 'Code',
    'save_tab_info_sfx'           => 'Save Information',
    'tab_saved_sfx'               => 'saved successfully.',
    'admin_notes_hint'            => 'You can save private administrative notes about this user here.',
    'admin_notes_label'           => 'Admin Notes',
    'admin_notes_placeholder'     => 'Write notes about the user...',
    'save_notes_btn'              => 'Save Notes',
    'username_readonly'           => 'Username (Read-only)',
    'registered_email_readonly'   => 'Registered Email (Read-only)',
    'no_email_address'            => 'No Email Address',
    'min_6_chars_placeholder'     => 'At least 8 characters',
    'repeat_password_placeholder' => 'Repeat password',
    'audit_trail_title'           => 'User & Profile Activity History (Audit Trail)',
    'audit_trail_subtitle'        => 'Recent changes made to this user account and profile',
    'audit_action_sfx'            => 'Actions',
    'audit_empty'                 => 'No activity history recorded yet.',
    'system_actor'                => 'System',
    'shield_groups_heading'       => 'User Role Groups (Shield Groups)',
    'active_permissions_sfx'      => 'Active Permissions',
    'module_categories_heading'   => 'Module Categories',
    'permissions_sfx'             => 'Permissions',
    'toggle_all_category'         => 'Select / Deselect All',
    'inherited_prefix'            => 'Inherited',
    'direct_badge'                => 'Direct',
    'update_roles_and_perms_btn'  => 'Update Roles & Permissions',
    'direct_perms_sfx'            => 'Direct Perm.',
    'direct_perms_tooltip'          => 'Directly assigned custom permissions (click to edit):',
    'direct_perms_readonly_tooltip' => 'Directly assigned custom permissions:',
    'filter_direct_perms_only'    => 'Only With Direct Perms',
    'direct_perms_category_title' => 'Direct Permissions',
    'direct_perms_category_hint'  => 'Custom permissions assigned directly to this user outside role groups.',
    'direct_perms_empty'          => 'No direct custom permissions are assigned to this user. You can assign direct permissions from the module categories on the left.',
    'you_badge'                   => 'You',
    'self_status_locked_hint'     => 'You cannot deactivate your own account',
    'self_delete_locked_hint'     => 'You cannot delete your own account',
    'protected_account_hint'      => 'Insufficient privilege level to manage this account',
    'quick_permissions_hint'      => 'Edit roles and permissions',
    'kpi_total_users'             => 'Total Users',
    'kpi_active_users'            => 'Active Accounts',
    'kpi_inactive_users'          => 'Inactive Accounts',
    'kpi_direct_perm_users'       => 'With Direct Perms',
    'last_active_col'             => 'Last Active',
    'never_active'                => 'Never signed in',
    'unsaved_perms_warning'       => 'You have unsaved role or permission changes.',
    'min_8_chars_placeholder'     => 'At least 8 characters (Upper/lower, digit, symbol)',
    'show_password'               => 'Show password',
    'hide_password'               => 'Hide password',
    'generate_password_btn'       => 'Generate Strong Password',
    'copy_password_btn'           => 'Copy Password',
    'password_copied'             => 'Copied!',
    'selected_file_prefix'        => 'Selected file:',
    'readonly_badge'              => 'Read-Only View',
    'readonly_notice'             => 'You are viewing this user account in read-only mode. You do not have permission to make changes.',
    'view_user_details'           => 'User Details',
    'view_only_hint'              => 'View user details (read-only)',
    'optimistic_conflict'         => 'This user record was modified in another session. Latest data has been loaded; please review and try again.',
    'image_size_exceeded'           => 'Selected image exceeds the 2 MB size limit.',
    'email_filter_placeholder'      => 'Search email...',
    'username_invalid_chars'        => 'Username may only contain letters, numbers, and dots (.).',
    'username_taken'                => 'This username is already taken.',
    'perm_panel'                  => [
        'group_sfx'                 => 'Groups',
        'permission_sfx'            => 'Perm.',
        'category_sfx'              => 'Categories',
        'selected_sfx'              => 'Active',
        'search_group_placeholder'  => 'Search role group...',
        'search_perm_placeholder'   => 'Search permission key or description...',
        'permission_matrix_heading' => 'Direct Custom Permission Matrix',
        'module_permissions_sfx'    => 'Module Permissions',
        'manifest_permissions_hint' => 'Assign custom permissions directly to this user outside role group inheritance.',
        'select_all'                => 'Select All',
        'clear_all'                 => 'Clear All',
        'select_all_in_category'    => 'Select Category',
        'deselect_all_in_category'  => 'Deselect Category',
        'saving'                    => 'Saving...',
        'reset_changes_btn'         => 'Revert Changes',
    ],
    // Google OAuth 2.0 sign-in & consent-verified registration
    'google_auth' => [
        'continue_with_google'      => 'Continue with Google',
        'or_divider'                => 'or',
        'complete_title'            => 'Complete Registration with Google',
        'complete_subtitle'         => 'Choose a username and accept the legal terms to create your account.',
        'verified_email_label'      => 'Verified Google Email',
        'verified_email_hint'       => 'Provided as verified by Google and cannot be changed during registration.',
        'username_label'            => 'Username',
        'username_hint'             => '3–30 characters; only letters, numbers, and dots (.) are allowed.',
        'complete_submit'           => 'Complete Registration & Sign In',
        'cancel_back'               => 'Back to Sign In',
        'disabled_or_unconfigured'  => 'Google sign-in is currently disabled or not configured on the server.',
        'registration_disabled'     => 'New user registrations are currently closed. Only existing accounts may sign in.',
        'cancelled'                 => 'Google sign-in was cancelled.',
        'invalid_state'             => 'Google security state check failed or expired. Please try again.',
        'oauth_error'               => 'Could not complete authentication with Google. Please try again later.',
        'unverified_email'          => 'A verified email address could not be retrieved from your Google account.',
        'session_expired'           => 'Your Google registration session expired. Please continue with Google again.',
        'account_inactive'          => 'This account is inactive or suspended and cannot sign in.',
        'link_conflict'             => 'This Google account is already linked to another user.',
        'create_failed'             => 'An unexpected error occurred while creating your account. Please try again.',
        'login_success'             => 'Signed in successfully with your Google account.',
        'register_success'          => 'Your account has been created and signed in with Google.',
    ],
    // Fallback username shown in the audit history for entries without a user
    'audit_system_user' => 'System',
];
