<?php
/*
Plugin Name: Inscription aux stands bénévoles
Description: Permet aux bénévoles de s'inscrire à des créneaux horaires pour des événements.
Version: 3.0
Author: Mélanie BOIVIN
*/

register_activation_hook(__FILE__, 'benevolat_install');
register_uninstall_hook(__FILE__, 'benevolat_uninstall');

/****
 * Déclaration des tables en BDD
 */
function benevolat_install() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();

    $table_events = $wpdb->prefix . 'benevolat_events'; 
    $table_slots = $wpdb->prefix . 'benevolat_slots';
    $table_registrations = $wpdb->prefix . 'benevolat_registrations';
    $table_event_desc = $wpdb->prefix . "event_description";



    $sql = "
    CREATE TABLE $table_events (
        id INT NOT NULL AUTO_INCREMENT,
        name VARCHAR(255),
        start DATETIME,
        end DATETIME,
        slot_duration INT,
        published TINYINT(1) DEFAULT 1,
        PRIMARY KEY (id)
    ) $charset_collate;

    CREATE TABLE $table_slots (
        id INT NOT NULL AUTO_INCREMENT,
        event_id INT,
        start DATETIME,
        end DATETIME,
        PRIMARY KEY (id)
    ) $charset_collate;

    CREATE TABLE $table_registrations (
        id INT NOT NULL AUTO_INCREMENT,
        slot_id INT,
        user_id INT,
        status VARCHAR(20),
        PRIMARY KEY (id)
    ) $charset_collate;
    ";

    $sql .= "
    CREATE TABLE $table_event_desc (
        id INT NOT NULL AUTO_INCREMENT,
        event_id INT NOT NULL,
        url VARCHAR(255),
        description TEXT,
        user_id INT,
        photo VARCHAR(255),
        musique VARCHAR(255),
        PRIMARY KEY (id),
        KEY event_id (event_id)
    ) $charset_collate;
    ";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
}

/**
 * Pour les bénévoles terrains connectés à wordpress, un menu personnalisé s'affiche dans la barre d'administration noire en haut
 */
// 

add_action('admin_bar_menu', 'menu_haut_benevolat', 100); 

function menu_haut_benevolat($admin_bar){ 

// On définit d'abord notre menu principal
    $admin_bar->add_menu( array(  
        'id'    => 'benevolat_user',  // On défini l'identifiant du menu
        'title' => 'Benevolat',  // On défini le titre du menu
        'meta'  => array(  
            'title' => __('Benevolat'),             
        ),  
    ));  

// On définit un premier sous-menu
    $admin_bar->add_menu( array(  
        'id'    => 'benevolat_calendrier',  
        'parent' => 'benevolat_user',  // On défini le menu parent
        'title' => 'Calendrier',  // Titre de mon sous menu
        'href'  => esc_url(site_url('index.php/benevolat/calendrier/')),  
        'meta'  => array(  
            'title' => __('Calendrier'),  
            'class' => 'menu-perso'  // On définit une class CSS si jamais on souhaite le personnaliser dans un second temps
        ),  
    )); 

// On définit un deuxieme sous-menu
    $admin_bar->add_menu( array(  
        'id'    => 'benevolat_modif_inscriptions',  
        'parent' => 'benevolat_user',  
        'title' => 'M inscrire',  
        'href'  => esc_url(site_url('index.php/benevolat/modifier-mes-inscriptions/')),  
        'meta'  => array(  
            'title' => __('Modifier mes inscriptions'),  
            'class' => 'menu-perso'  
        ),  
    ));  

    // On définit un troisième sous-menu
    $admin_bar->add_menu( array(  
        'id'    => 'benevolat_recap_deja_inscrit',  
        'parent' => 'benevolat_user',  
        'title' => 'Qui est déjà inscrit ?',  
        'href'  => esc_url(site_url('index.php/benevolat/qui-est-deja-inscrit/')),  
        'meta'  => array(  
            'title' => __('Qui est déjà inscrit ?'),  
            'class' => 'menu-perso'  
        ),  
    ));  
}  

/**
 * Pour les admin wordpress, le menu "bénévolat" permet de créer, modifier, supprimer des évènements
 */

function benevolat_admin_menu() {
    add_menu_page('Événements Bénévolat', 'Bénévolat', 'manage_options', 'benevolat', 'benevolat_admin_page');

    // Sous-page : Inscrire un bénévole
    add_submenu_page(
        'benevolat',
        'Inscrire un bénévole',
        'Inscrire un bénévole',
        'manage_options',
        'benevolat_inscrire_benevole',
        'benevolat_inscrire_benevole_page'
    );
}
add_action('admin_menu', 'benevolat_admin_menu');
/*
add_action('admin_menu', function() {
    remove_submenu_page('benevolat', 'benevolat_inscrire_benevole');
});
*/


function benevolat_admin_scripts($hook) {
    if ($hook !== 'toplevel_page_benevolat') return;
    wp_enqueue_script('jquery');

    // Nécessaire pour utiliser la médiathèque (wp.media)
    wp_enqueue_media();

    wp_enqueue_script(
        'benevolat-admin-js',
        plugin_dir_url(__FILE__) . 'benevolat-admin.js',
        array('jquery'),
        null,
        true
    );
    wp_enqueue_script(
        'benevolat-table-sort',
        plugin_dir_url(__FILE__) . 'benevolat-table-sort.js',
        array(),
        null,
        true
    );

    wp_enqueue_editor(); // TinyMCE
}
add_action('admin_enqueue_scripts', 'benevolat_admin_scripts');


function benevolat_manage_event() {
    global $wpdb;
    $table = $wpdb->prefix . 'benevolat_events';
    $table_desc   = $wpdb->prefix . 'event_description';
    $id = intval($_POST['event_id']);
    $action = $_POST['action_type'];

    if ($action === 'delete') {
        $wpdb->delete($table, ['id' => $id]);
        $wpdb->delete($wpdb->prefix . 'benevolat_slots', ['event_id' => $id]);
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}benevolat_registrations WHERE slot_id IN (SELECT id FROM {$wpdb->prefix}benevolat_slots WHERE event_id = %d)", $id));
        wp_send_json_success("Événement supprimé.");
    }

    if ($action === 'toggle') {
        $current = $wpdb->get_var($wpdb->prepare("SELECT published FROM $table WHERE id = %d", $id));
        $new = $current ? 0 : 1;
        $wpdb->update($table, ['published' => $new], ['id' => $id]);
        wp_send_json_success($new ? "Événement affiché." : "Événement masqué.");
    }


    if ($action === 'duplicate') {
        $event = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id));
        if (!$event) wp_send_json_error("Événement introuvable.");
  
        $event_description = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_desc WHERE event_id=%d", $id));
        if (!$event_description) wp_send_json_error("Description de Événement introuvable.");

        $new_date = date('Y-m-d', strtotime($event->start . ' +1 day'));
        $start = $new_date . ' ' . date("H:i", strtotime($event->start));
        $end = $new_date . ' ' . date("H:i", strtotime($event->end));
        
        $duration = $event->slot_duration;

        $wpdb->insert($table, [
            'name' => $event->name . ' (J2)',
            'start' => $start,
            'end' => $end,
            'slot_duration' => $duration,
            'published' => 1
        ]);
        $new_event_id = $wpdb->insert_id;

        $wpdb->insert($table_desc , [
            'url' => $event_description->url,
            'description' => $event_description->description,
            'photo' => $event_description->photo,
            'user_id' => $event_description->user_id, 
            'event_id' => $new_event_id
        ]);

        $start_time = strtotime($start);
        $end_time = strtotime($end);
        while ($start_time < $end_time) {
            $slot_end = $start_time + $duration * 60;
            $wpdb->insert($wpdb->prefix . 'benevolat_slots', [
                'event_id' => $new_event_id,
                'start' => date('Y-m-d H:i:s', $start_time),
                'end' => date('Y-m-d H:i:s', $slot_end)
            ]);
            $start_time = $slot_end;
        }

        wp_send_json_success("Événement dupliqué pour le " . date('d/m/Y', strtotime($new_date)));
    }
    wp_send_json_error("Action non reconnue.");
}
add_action('wp_ajax_benevolat_manage_event', 'benevolat_manage_event');

// Récupérer les infos actuelles (nom évènement + éventuelles infos complémentaires)
add_action('wp_ajax_get_event_description', function () {
    global $wpdb;
    $table_desc   = $wpdb->prefix . 'event_description';
    $table_events = $wpdb->prefix . 'benevolat_events';

    $event_id = intval($_GET['event_id'] ?? 0);
    if (!$event_id) wp_send_json_error('ID manquant', 400);

    $event_name = $wpdb->get_var($wpdb->prepare("SELECT name FROM $table_events WHERE id=%d", $event_id));
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT url, description, photo, user_id FROM $table_desc WHERE event_id=%d",
        $event_id
    ), ARRAY_A);

    wp_send_json_success([
        'event_name' => $event_name ?: '',
        'description'=> $row['description'] ?? '',
        'photo' => $row['photo'] ?? '',
        'user_id' => $row['user_id'] ?? 0,
        'url' => $row['url'] ?? ''
    ]);
});



function save_event_description() {
    global $wpdb;

    $table_events = $wpdb->prefix . 'benevolat_events'; 
    $table_event_desc = $wpdb->prefix . "event_description";

    $event_id    = intval($_POST['event_id']);
    $event_name  = sanitize_text_field($_POST['event_name'] ?? '');
    $desc        = wp_kses_post($_POST['description'] ?? '');
    $photo       = sanitize_text_field($_POST['photo'] ?? '');
    $referent    = intval($_POST['referent'] ?? 0);
    $url         = sanitize_text_field($_POST['url'] ?? '');

    if($event_name !== ''){
        $wpdb->update(
            $table_events,
            ['name' => $event_name],
            ['id' => $event_id ]
        );
    }

    // Vérifier si une description existe déjà
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM $table_event_desc  WHERE event_id=%d", $event_id
    ));

    if ($existing) {
        $wpdb->update(
            $table_event_desc ,
            [
                'description' => $desc,
                'user_id'     => $referent,
                'photo'       => $photo,
                'url'         => $url
            ],
            [ 'id' => $existing ]
        );
    } else {
        $wpdb->insert(
            $table_event_desc,
            [
                'event_id'    => $event_id,
                'description' => $desc,
                'photo'       => $photo,
                'user_id'     => $referent,
                'url'         => $url
            ]
        );
    }

    wp_send_json_success("Informations enregistrées avec succès !");
}
add_action('wp_ajax_save_event_description', 'save_event_description');


function benevolat_admin_page() {
    global $wpdb;
    $table = $wpdb->prefix . 'benevolat_events';

    // Traitement création d’un événement
    if (isset($_POST['create_event'])) {
        $name = sanitize_text_field($_POST['name']);
        $start = $_POST['start'];
        $end = $_POST['end'];
        $duration = intval($_POST['duration']);

        $wpdb->insert($table, [
            'name' => $name,
            'start' => $start,
            'end' => $end,
            'slot_duration' => $duration,
            'published' => 1
        ]);
        $event_id = $wpdb->insert_id;

        $start_time = strtotime($start);
        $end_time = strtotime($end);
        while ($start_time < $end_time) {
            $slot_end = $start_time + $duration * 60;
            $wpdb->insert($wpdb->prefix . 'benevolat_slots', [
                'event_id' => $event_id,
                'start' => date('Y-m-d H:i:s', $start_time),
                'end' => date('Y-m-d H:i:s', $slot_end)
            ]);
            $start_time = $slot_end;
        }

        echo '<div class="updated"><p>✅ Événement créé avec succès.</p></div>';
    }

    // Valeurs par défaut pour les filtres
    $today = current_time('Y-m-d');
    $filter_date = $_GET['filter_date'] ?? $today;
    $filter_visibility = $_GET['filter_visibility'] ?? '1'; // 1 = visibles uniquement
    $disable_date_filter = isset($_GET['disable_date_filter']) ? true : false;

    // Pagination
    $events_per_page = 10;
    $page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
    $offset = ($page - 1) * $events_per_page;

    // Formulaire de filtres
    echo '<form method="get" style="margin-bottom:20px;">';
    echo '<input type="hidden" name="page" value="benevolat">';
    echo 'Afficher aussi les événements masqués : ';
    echo '<select name="filter_visibility">';
    echo '<option value="1"' . ($filter_visibility === '1' ? ' selected' : '') . '>Non masqués uniquement</option>';
    echo '<option value=""' . ($filter_visibility === '' ? ' selected' : '') . '>Tous</option>';
    echo '<option value="0"' . ($filter_visibility === '0' ? ' selected' : '') . '>Masqués uniquement</option>';
    echo '</select> ';
    echo 'À partir du : ';
    echo '<input type="date" name="filter_date" value="' . esc_attr($filter_date) . '"' . ($disable_date_filter ? ' disabled' : '') . '>';
    echo ' <label><input type="checkbox" name="disable_date_filter" value="1"' . ($disable_date_filter ? ' checked' : '') . '> Désactiver le filtre sur la date</label> ';
    echo '<input type="submit" value="Filtrer" class="button">';
    echo '</form>';

    // Bouton d'ouverture de la popup
    echo '<button id="openEventModal" class="button button-primary" type="button" style="margin-bottom:20px;">Créer un événement</button>';

    // Modale HTML pour la création d'événement
    $default_start = $today . 'T10:00';
    $default_end = $today . 'T18:00';
    echo '
    <div id="eventModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
      <div style="background:#fff; padding:20px; border-radius:8px; max-width:350px; margin:auto; position:relative;">
        <button id="closeEventModal" style="position:absolute; top:10px; right:10px; background:none; border:none; font-size:1.2em;">&times;</button>
        <h2>Créer un événement</h2>
        <form method="post" id="eventCreateForm">
          <label>Nom :<br><input type="text" name="name" required></label><br><br>
          <label>Début :<br><input type="datetime-local" name="start" value="' . esc_attr($default_start) . '" required></label><br><br>
          <label>Fin :<br><input type="datetime-local" name="end" value="' . esc_attr($default_end) . '" required></label><br><br>
          <label>Durée créneau (minutes) :<br><input type="number" name="duration" value="120" required></label><br><br>
          <input type="submit" name="create_event" class="button button-primary" value="Créer">
        </form>
      </div>
    </div>
    ';

    // Script JS pour la popup
    echo '
    <script>
    document.addEventListener("DOMContentLoaded", function() {
      var openBtn = document.getElementById("openEventModal");
      var modal = document.getElementById("eventModal");
      var closeBtn = document.getElementById("closeEventModal");
      if(openBtn && modal && closeBtn) {
        openBtn.onclick = function() { modal.style.display = "flex"; }
        closeBtn.onclick = function() { modal.style.display = "none"; }
        window.onclick = function(event) {
          if(event.target == modal) { modal.style.display = "none"; }
        }
      }
    });
    </script>
    ';

    // Modale pour la description evenement
    echo '
    <div id="modalDescription" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:9999; justify-content:center; align-items:center;">
        <div class="bene-modal-content" style="background:#fff; padding:20px; border-radius:8px; max-width:500px; margin:auto; position:relative; max-height:80vh; overflow-y:scroll;">
            <span id="closeModalDescription" class="bene-close" style="position:absolute; top:10px; right:10px; cursor:pointer;">&times;</span>
            <h2>Informations complémentaires</h2>

            <form id="eventDescriptionForm">
            <input type="hidden" name="event_id" id="desc_event_id">

            <label>Nom de l’événement :</label><br>
            <input type="text" name="event_name" id="desc_event_name" placeholder="Nom de l’événement"><br><br>

            <label>URL externe : </label><br>
            <input type="text" name="url" id="desc_url" placeholder="https://..." style="width:100%;"><br><br>

            <label> Référent : </label><br>
            <select name="referent" id="desc_referent" style="width:100%;">
    ';

    //  récupérer les utilisateurs et générer les <option> *
    $users = get_users();
    foreach ( $users as $user ) {
        echo '<option value="' . $user->ID . '">' . esc_html( $user->display_name ) . '</option>';
    }

    echo '
            </select>

            <label>Image mise en avant :</label><br>
            <input type="text" name="photo" id="desc_photo" placeholder="URL de l’image" readonly style="width:100%; max-width:100%;"><br>
            <button type="button" class="button" id="select_desc_photo">Choisir dans la bibliothèque</button>
            <br><br>

            <div id="desc_photo_preview_wrapper" style="display:none; margin-bottom:15px;">
                <strong>Prévisualisation :</strong><br>
                <img id="desc_photo_preview" src="" alt="Prévisualisation de l’image" style="width:126.65px; height:126.65px; border:1px solid #ddd; margin-top:5px;">
            </div>

            <label>Description :</label><br>
            <textarea name="description" id="desc_description" rows="3"></textarea><br><br>
            <br><br>
            <button type="submit" class="button button-primary">Enregistrer</button>
            </form>

            <div id="descFeedback"></div>
        </div>
    </div>
    ';
    
    // Requête filtrée
    $where = 'WHERE 1=1';
    if (!$disable_date_filter && !empty($filter_date)) {
        $where .= $wpdb->prepare(" AND DATE(start) >= %s", $filter_date);
    }
    if ($filter_visibility !== '') {
        $where .= $wpdb->prepare(" AND published = %d", intval($filter_visibility));
    }

    // Compter le nombre total d'événements pour la pagination
    $total_events = $wpdb->get_var("SELECT COUNT(*) FROM $table $where");
    $total_pages = ceil($total_events / $events_per_page);

    // Récupérer les événements paginés
    $events = $wpdb->get_results("SELECT * FROM $table $where ORDER BY start DESC LIMIT $events_per_page OFFSET $offset");

    if ($events) {
        echo '<table class="widefat benevolat-table">';
        echo '<thead><tr>';
        echo '<th class="sortable" data-sort="name">Nom <span class="sort-indicator">⇅</span></th>';
        echo '<th class="sortable" data-sort="start">Date <span class="sort-indicator">⇅</span></th>';
        echo '<th class="sortable" data-sort="start">Début <span class="sort-indicator">⇅</span></th>';
        echo '<th class="sortable" data-sort="end">Fin <span class="sort-indicator">⇅</span></th>';
        echo '<th>Statut</th>';
        echo '<th class="sortable" data-sort="start">Nb réponses <span class="sort-indicator">⇅</span><</th>';
        echo '<th class="sortable" data-sort="start">Nb créneaux OK <span class="sort-indicator">⇅</span></th>';
        echo '<th>Actions</th>';
        echo '</tr></thead><tbody>';
        foreach ($events as $event) {
            $status = $event->published ? '✅ Visible' : '🚫 Masqué';

            // Récupérer le nb d'inscrit aux créneaux de l'événement
            $Nb_creneaux = $wpdb->get_var($wpdb->prepare("SELECT count(*) as nb_slot FROM {$wpdb->prefix}benevolat_slots WHERE event_id = %d",$event->id));
            $Nb_answers = $wpdb->get_var($wpdb->prepare("SELECT count(distinct user_id) as nb_anwers FROM {$wpdb->prefix}benevolat_registrations r INNER JOIN {$wpdb->prefix}benevolat_slots bs on bs.id = r.slot_id WHERE event_id = %d",$event->id));
            $Nb_answers_ok = $wpdb->get_var($wpdb->prepare("SELECT count(distinct slot_id) as nb_anwers_ok FROM {$wpdb->prefix}benevolat_registrations r INNER JOIN {$wpdb->prefix}benevolat_slots bs on bs.id = r.slot_id WHERE status = 'confirmed' and event_id = %d",$event->id));
            echo '<tr>';
            echo '<td>' . esc_html($event->name) . '</td>';
            echo '<td>' . esc_html(date("d/m/Y", strtotime($event->start))) . '</td>';
            echo '<td>' . esc_html(date("H:i", strtotime($event->start))) . '</td>';
            echo '<td>' . esc_html(date("H:i", strtotime($event->end))) . '</td>';
            echo '<td>' . $status . '</td>';
            echo '<td>' . $Nb_answers . '</td>';
            echo '<td>' . $Nb_answers_ok . ' / ' . $Nb_creneaux . '</td>';
            echo '<td>
                <button class="benevolat-action button" data-id="' . $event->id . '" data-action="duplicate">📄 Dupliquer</button>
                <button class="benevolat-action button" data-id="' . $event->id . '" data-action="toggle">' . ($event->published ? '🚫 Masquer' : '👁️ Afficher') . '</button>
                <button class="benevolat-action button" data-id="' . $event->id . '" data-action="delete" onclick="return confirm(\'Supprimer cet événement ?\')">🗑️Supprimer</button>
                <button class="benevolat-action button" data-id="' . $event->id . '" data-action="describe">💡 Infos complémentaires </button>    
                <a href="' . esc_url(admin_url('admin.php?page=benevolat_inscrire_benevole&event_id=' . $event->id)) . '" class="button">✏️ Inscrire un bénévole</a>
            </td>';
            echo '</tr>';
        }
        echo '</tbody></table>';

        

        // Pagination
        if ($total_pages > 1) {
            echo '<div class="pagination" style="margin:20px 0;text-align:center;">';
            for ($i = 1; $i <= $total_pages; $i++) {
                $url = add_query_arg(array_merge($_GET, ['paged' => $i]));
                if ($i == $page) {
                    echo '<span style="margin:0 5px;font-weight:bold;">' . $i . '</span>';
                } else {
                    echo '<a href="' . esc_url($url) . '" style="margin:0 5px;">' . $i . '</a>';
                }
            }
            echo '</div>';
        }
    } else {
        echo '<p>Aucun événement trouvé.</p>';
    }
}

/**
 * Côté utilisateur, le shortcode benevolat_recap_benevole permet de lister les personnes déjà inscrites à des évènements
 * L'affichage se fait par évènement, puis par bénévole, pour chaque créneau disponible.
 * Les créneaux non répondus ou refusés sont affichés également (comme sur un framadate)
 * pour savoir s'il faut relancer ou non.
 */

add_shortcode('benevolat_recap_benevole', 'benevolat_affichage_recap_par_benevole');
function benevolat_affichage_recap_par_benevole() {
    global $wpdb;

    // Récupérer tous les événements
    $events = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}benevolat_events WHERE start >= NOW() ORDER BY start");

    if (empty($events)) {
        return "<p>Aucun événement trouvé.</p>";
    }

    $output = "<h2>Récapitulatif des inscriptions par évènement</h2>";

    foreach ($events as $event) {
        $output .= "<h3>" . esc_html($event->name) . "</h3>";

        // Récupérer les créneaux de l'événement
        $slots = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}benevolat_slots WHERE event_id = {$event->id} ORDER BY start");

        if (empty($slots)) {
            $output .= "<p>Aucun créneau pour cet événement.</p>";
            continue;
        }

        // Récupérer les inscriptions pour ces créneaux
        $registrations = $wpdb->get_results("
            SELECT r.user_id, r.slot_id, r.status, u.display_name
            FROM {$wpdb->prefix}benevolat_registrations r
            JOIN {$wpdb->prefix}users u ON r.user_id = u.ID
            WHERE r.slot_id IN (" . implode(',', array_map(function($s) { return $s->id; }, $slots)) . ")
            ORDER BY u.display_name
        ");

        // Regrouper les inscriptions par utilisateur
        $user_data = [];
        foreach ($registrations as $reg) {
            if (!isset($user_data[$reg->user_id])) {
                $user_data[$reg->user_id] = [
                    'name' => $reg->display_name,
                    'slots' => []
                ];
            }
            $user_data[$reg->user_id]['slots'][$reg->slot_id] = $reg->status;
        }

        // Construire le tableau
        $output .= "<table class='benevolat-recap-table' style='border-collapse: collapse; width: 100%; margin-bottom: 30px;'>";
        $output .= "<thead><tr><th style='border: 1px solid #ccc; padding: 8px;'>Bénévole</th>";

        foreach ($slots as $slot) {
            $day = date("d/m/Y", strtotime($slot->start));
            $start = date("H:i", strtotime($slot->start));
            $end = date("H:i", strtotime($slot->end));
            $output .= "<th style='border: 1px solid #ccc; padding: 8px;'>{$day}<br>{$start} - {$end}</th>";
        }

        $output .= "</tr></thead><tbody>";

        if (empty($user_data)) {
            $output .= "<tr><td colspan='" . (count($slots)+1) . "' style='border: 1px solid #ccc; padding: 8px;'>Aucune inscription trouvée.</td></tr>";
        } else {
            foreach ($user_data as $user) {
                $output .= "<tr><td style='border: 1px solid #ccc; padding: 8px;'>" . esc_html($user['name']) . "</td>";
                foreach ($slots as $slot) {
                    $status = isset($user['slots'][$slot->id]) ? $user['slots'][$slot->id] : 'unknown';
                    $symbol = [
                        'confirmed' => '🟢',
                        'optional' => '🟠',
                        'declined' => '🔴',
                        'unknown' => '❓'
                    ][$status];
                    $output .= "<td style='border: 1px solid #ccc; padding: 8px; text-align: center;'>{$symbol}</td>";
                }
                $output .= "</tr>";
            }
        }

        $output .= "</tbody></table>";
    }

    return $output;
}

/**
 * Côté utilisateur, le shortcode benevolat_inscription_V2 permet à un bénévole de s'inscrire à un évènement AVEC DESCRIPTION.
 * Il doit être connecté pour pouvoir indiquer s'il sera présent à un ou plusieurs créneaux de chaque évènement.
 */


add_shortcode('benevolat_inscription_V2', 'benevolat_inscription_table_V2');
function benevolat_inscription_table_V2() {
    $login_url = wp_login_url(get_permalink());
    if (!is_user_logged_in()) {
        return '<p>Veuillez vous connecter pour vous inscrire.</p> <a href="' . esc_url($login_url) . '">Se connecter</a>';
    }

    global $wpdb;
    $user_id = get_current_user_id();
    $today = date('Y-m-d');
    $events = $wpdb->get_results("SELECT d.description, d.photo, d.url, d.user_id, e.* FROM {$wpdb->prefix}benevolat_events e
    LEFT JOIN {$wpdb->prefix}event_description d on d.event_id = e.id
    WHERE e.end >= '{$today} 00:00:00' ORDER BY start ASC");

    $output = '';

    // Traitement de l'enregistrement des choix
    if (isset($_POST['benevolat_submit'])) {
        
        $choices_json = stripslashes($_POST['benevolat_choices'] ?? '');
        $choices = json_decode($choices_json, true);

        if (is_array($choices)) {
            foreach ($choices as $slot_id => $status) {
                $existing = $wpdb->get_row("SELECT id FROM {$wpdb->prefix}benevolat_registrations WHERE slot_id = $slot_id AND user_id = $user_id");
                if ($existing) {
                    $wpdb->update(
                        "{$wpdb->prefix}benevolat_registrations",
                        ['status' => $status],
                        ['id' => $existing->id]
                    );
                } else {
                    $wpdb->insert(
                        "{$wpdb->prefix}benevolat_registrations",
                        [
                            'slot_id' => $slot_id,
                            'user_id' => $user_id,
                            'status'  => $status
                        ]
                    );
                }
            }
            $output .= '<div class="updated"><p>✅ Vos choix ont bien été enregistrés.</p></div>';
        }
    }

    $output .= '<form method="post" action="' . esc_url($_SERVER['REQUEST_URI']) . '">';

    foreach ($events as $event) {
        // Récupérer les créneaux de l'évènement
        $slots = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}benevolat_slots 
            WHERE event_id = {$event->id} 
            ORDER BY start ASC"
        );
        if (empty($slots)) {
            continue;
        }

        // Préparation date & heures
        $jour        = date_i18n('d', strtotime($event->start));
        $mois        = date_i18n('M', strtotime($event->start));
        $heure_debut = date_i18n('H:i', strtotime($event->start));
        $heure_fin   = date_i18n('H:i', strtotime($event->end));

        // Référent
        $referent_name = '';
        if (!empty($event->user_id)) {
            $referent_user = get_userdata($event->user_id);
            if ($referent_user) {
                $referent_name = $referent_user->display_name;
            }
        }

        // ---- Wrapper : une "ligne" par événement ----
        $output .= '<div class="benevolat-event-row">';

        // ================= COLONNE 1 : DATE =================
        $output .= '<div class="benevolat-event-col benevolat-event-col-date">';
        $output .= '<div class="tribe-events-widget-events-list__event-date-tag">';
        $output .= '<span class="tribe-events-widget-events-list__event-date-tag-daynum tribe-common-h2">'
            . esc_html($jour)
            . '</span>';
        $output .= '<span class="tribe-events-widget-events-list__event-date-tag-month tribe-common-h4--min-medium">'
            . esc_html($mois)
            . '</span>';
        $output .= '</div>';
        $output .= '</div>';

        // ============ COLONNE 2 : NOM + PHOTO + HEURES ============
        $output .= '<div class="benevolat-event-col benevolat-event-col-main">';
        $output .= '<h3 class="benevolat-event-title">' . esc_html($event->name) . '</h3>';

        if (!empty($event->photo)) {
            $output .= '<div class="benevolat-event-photo">'
                . '<img src="' . esc_url($event->photo) . '" alt="' . esc_attr($event->name) . '" />'
                . '</div>';
        }

        $output .= '<p class="benevolat-event-time">De '
            . esc_html($heure_debut) . ' à ' . esc_html($heure_fin)
            . '</p>';

        $output .= '</div>';

        // ====== COLONNE 3 : RÉFÉRENT + DESCRIPTION + LIEN ======
        $output .= '<div class="benevolat-event-col benevolat-event-col-info">';

        if (!empty($referent_name)) {
            $output .= '<p class="benevolat-event-referent"><strong>Référent :</strong> '
                . esc_html($referent_name) . '</p>';
        }

        if (!empty($event->description)) {
            $safe_html = wp_kses_post($event->description);
            $output .= '<div class="benevolat-event-description">'
                . wpautop($safe_html)
                . '</div>';
        }

        if (!empty($event->url)) {
            $output .= '<p class="benevolat-event-link">'
                . '<a href="' . esc_url($event->url) . '" target="_blank" rel="noopener noreferrer">'
                . 'Plus d\'infos'
                . '</a></p>';
        }

        $output .= '</div>';

        // ============ COLONNE 4 : CRÉNEAUX (HEURES ONLY) ============
        $output .= '<div class="benevolat-event-col benevolat-event-col-slots">';
        $output .= '<table class="benevolat-table benevolat-event-slots"><thead><tr><th>Créneaux</th>';

        // En-têtes de colonnes : un par créneau (uniquement horaires)
        foreach ($slots as $slot) {
            $start = date('H:i', strtotime($slot->start));
            $end   = date('H:i', strtotime($slot->end));
            $output .= "<th>{$start} - {$end}</th>";
        }

        $output .= '</tr></thead><tbody><tr><td>Votre choix</td>';

        // Ligne unique : l'utilisateur connecté
        foreach ($slots as $slot) {
            $registration = $wpdb->get_row(
                "SELECT status FROM {$wpdb->prefix}benevolat_registrations 
                WHERE slot_id = {$slot->id} AND user_id = {$user_id}"
            );
            $status = $registration ? $registration->status : 'unknown';

            $symbols = [
                'confirmed' => '🟢',
                'optional'  => '🟡',
                'declined'  => '🔴',
                'unknown'   => '❓',
            ];
            $symbol = isset($symbols[$status]) ? $symbols[$status] : '❓';

            $output .= "<td class='choice-cell' data-slot='{$slot->id}' data-status='{$status}' style='text-align:center; font-size:1.5em; cursor:pointer;'>{$symbol}</td>";
        }

        $output .= '</tr></tbody></table>';
        $output .= '</div>'; // fin col 4

        $output .= '</div>'; // fin .benevolat-event-row
    }

    $output .= '<input type="hidden" name="benevolat_choices" id="benevolat_choices">';
    $output .= '<input type="submit" name="benevolat_submit" value="Valider mes choix">';
    $output .= '</form>';

    return $output;
}

/**
 * Côté utilisateur, le shortcode benevolat_inscription permet à un bénévole de s'inscrire à un évènement.
 * Il doit être connecté pour pouvoir indiquer s'il sera présent à un ou plusieurs créneaux de chaque évènement.
 */


add_shortcode('benevolat_inscription', 'benevolat_inscription_table');
function benevolat_inscription_table() {
    $login_url = wp_login_url(get_permalink());
    if (!is_user_logged_in()) {
        return '<p>Veuillez vous connecter pour vous inscrire.</p> <a href="' . esc_url($login_url) . '">Se connecter</a>';
    }

    global $wpdb;
    $user_id = get_current_user_id();
    $today = date('Y-m-d');
    $events = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}benevolat_events WHERE end >= '{$today} 00:00:00' ORDER BY start ASC");

    $output = '';

    // Traitement de l'enregistrement des choix
    if (isset($_POST['benevolat_submit'])) {
        
        $choices_json = stripslashes($_POST['benevolat_choices'] ?? '');
        $choices = json_decode($choices_json, true);

        if (is_array($choices)) {
            foreach ($choices as $slot_id => $status) {
                $existing = $wpdb->get_row("SELECT id FROM {$wpdb->prefix}benevolat_registrations WHERE slot_id = $slot_id AND user_id = $user_id");
                if ($existing) {
                    $wpdb->update(
                        "{$wpdb->prefix}benevolat_registrations",
                        ['status' => $status],
                        ['id' => $existing->id]
                    );
                } else {
                    $wpdb->insert(
                        "{$wpdb->prefix}benevolat_registrations",
                        [
                            'slot_id' => $slot_id,
                            'user_id' => $user_id,
                            'status'  => $status
                        ]
                    );
                }
            }
            $output .= '<div class="updated"><p>✅ Vos choix ont bien été enregistrés.</p></div>';
        }
    }

    $output .= '<form method="post" action="' . esc_url($_SERVER['REQUEST_URI']) . '">';

    foreach ($events as $event) {
        // Récupérer les créneaux de l'événement
        $slots = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}benevolat_slots WHERE event_id = {$event->id} ORDER BY start ASC");
        if (empty($slots)) continue;

        $output .= '<h3>' . esc_html($event->name) . '</h3>';
        $output .= '<table class="benevolat-table" style="margin-bottom:30px;"><thead><tr><th>Créneau</th>';

        // En-têtes de colonnes : un par créneau
        foreach ($slots as $slot) {
            $day = date('d/m/Y', strtotime($slot->start));
            $start = date('H:i', strtotime($slot->start));
            $end = date('H:i', strtotime($slot->end));
            $output .= "<th>{$day}<br>{$start} - {$end}</th>";
        }
        $output .= '</tr></thead><tbody><tr><td>Votre choix</td>';

        // Ligne unique : l'utilisateur connecté
        foreach ($slots as $slot) {
            $registration = $wpdb->get_row("SELECT status FROM {$wpdb->prefix}benevolat_registrations WHERE slot_id = {$slot->id} AND user_id = {$user_id}");
            $status = $registration ? $registration->status : 'unknown';
            $symbol = [
                'confirmed' => '🟢',
                'optional'  => '🟠',
                'declined'  => '🔴',
                'unknown'   => '❓'
            ][$status];

            $output .= "<td class='choice-cell' data-slot='{$slot->id}' data-status='{$status}' style='text-align:center; font-size:1.5em; cursor:pointer;'>{$symbol}</td>";
        }
        $output .= '</tr></tbody></table>';
    }

    $output .= '<input type="hidden" name="benevolat_choices" id="benevolat_choices">';
    $output .= '<input type="submit" name="benevolat_submit" value="Valider mes choix">';
    $output .= '</form>';

    return $output;
}


/**
 * La fonction benevolat_enqueue_scripts permet d'afficher les évènements sur un calendrier via Full Calendar JS
 */


add_action('wp_enqueue_scripts', 'benevolat_enqueue_scripts');
function benevolat_enqueue_scripts() {
    wp_enqueue_style('fullcalendar-css', 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css');
    wp_enqueue_script('fullcalendar-js', 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js', array(), null, true);
    wp_enqueue_script('fullcalendar-fr', 'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/locales/fr.global.min.js', array('fullcalendar-js'), null, true);
    wp_enqueue_script('benevolat-calendar-js', plugin_dir_url(__FILE__) . 'benevolat-calendar.js', array('fullcalendar-js'), null, true);

    global $wpdb;

    // Récupère tous les créneaux, avec les inscriptions confirmées si elles existent
    $slots = $wpdb->get_results("
        SELECT s.id, s.event_id, s.start AS start_time, s.end AS end_time,
               r.user_id, r.status, u.display_name, e.name AS event_name, d.description as event_description, d.photo as event_photo
        FROM {$wpdb->prefix}benevolat_slots s
        LEFT JOIN {$wpdb->prefix}benevolat_registrations r
            ON s.id = r.slot_id AND r.status = 'confirmed'
        LEFT JOIN {$wpdb->users} u ON r.user_id = u.ID
        LEFT JOIN {$wpdb->prefix}benevolat_events e ON s.event_id = e.id
        LEFT JOIN {$wpdb->prefix}event_description d ON d.event_id = e.id
    ");

    $events = array();
    foreach ($slots as $slot) {

        // Vérifie si l'événement est publié
        $event_published = $wpdb->get_var("
            SELECT published FROM {$wpdb->prefix}benevolat_events WHERE id = {$slot->event_id}
        ");

        if (!$event_published) {
            continue; // Ignore les événements non publiés
        }

        // Si une inscription confirmée existe, afficher le nom du bénévole
        $isConfirmed = !empty($slot->user_id) && $slot->status === 'confirmed';
        $isFree = !$isConfirmed;

        $color = $isConfirmed ? substr(md5($slot->user_id), 0, 6) : 'cccccc';
        $borderColor = '#' . $color;
        $backgroundColor = $isConfirmed ? '#' . $color : '#f0f0f0';
        $title = $isConfirmed ? esc_html($slot->display_name) : 'Créneau libre';


        $events[] = array(
            'title' => $title,
            'start' => $slot->start_time,
            'end' => $slot->end_time,
            'borderColor' => $borderColor,
            'backgroundColor' => $backgroundColor,
            'textColor' => '#000000',
            'groupId' => $slot->event_name,
            'classNames' => $isFree ? ['slot-libre'] : [],
            'extendedProps' => array(
                'eventName' => $slot->event_name,
                'isFree' => $isFree,
                'eventPhoto' => $slot->event_photo,
                'eventDescription'=> $slot->event_description
            )
);

    }

    wp_localize_script('benevolat-calendar-js', 'benevolatEvents', $events);
}




function benevolat_event_color($event_id) {
    $hash = md5($event_id);
    return '#' . substr($hash, 0, 6); // couleur hexadécimale
}


function get_event_name_by_id($event_id) {
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare("SELECT name FROM {$wpdb->prefix}benevolat_events WHERE id = %d", $event_id));
}

function benevolat_affichage_calendrier() {
    return '<div id="calendar-volunteer"></div>';
}
add_shortcode('benevolat_calendrier', 'benevolat_affichage_calendrier');

function benevolat_uninstall() {
      // Si vous souhaitez supprimer TOUTES les inscriptions des bénévoles en base de données à la désinstallation du plugin, décommentez les lignes ci-dessous :
    /*
    global $wpdb;
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}benevolat_events");
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}benevolat_slots");
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}benevolat_registrations");
    */
}


function benevolat_enqueue_responsive_css() {
    wp_enqueue_style(
        'benevolat-responsive-css',
        plugin_dir_url(__FILE__) . 'responsive-benevolat.css',
        array(),
        null
    );
}
add_action('wp_enqueue_scripts', 'benevolat_enqueue_responsive_css');


function benevolat_add_meta_viewport() {
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
}
add_action('wp_head', 'benevolat_add_meta_viewport');


function benevolat_enqueue_choice_handler() {
    wp_enqueue_script(
        'framadate-choice-handler',
        plugin_dir_url(__FILE__) . 'framadate_choice_handler.js',
        array(),
        null,
        true
    );
}
add_action('wp_enqueue_scripts', 'benevolat_enqueue_choice_handler');


function afficher_lien_inscription_evenement() {
    if (!is_user_logged_in()) {
        // Génère l'URL de connexion avec redirection vers la page actuelle
        $login_url = wp_login_url(get_permalink());
        return '<a href="' . esc_url($login_url) . '">S\'inscrire à un évènement</a>';
    } else {
        // Si connecté, redirige vers la page bénévolat
        $benevolat_url = site_url('index.php/benevolat/modifier-mes-inscriptions');
        return '<a href="' . esc_url($benevolat_url) . '">S\'inscrire à un évènement</a>';
    }
}
add_shortcode('lien_inscription_evenement', 'afficher_lien_inscription_evenement');

add_action('init', function() {
    // Crée un emplacement de menu si nécessaire
    register_nav_menu('benevolat-menu', 'Menu Bénévolat');
});

add_action('wp_nav_menu_items', function($items, $args) {
    if ($args->theme_location === 'primary' && is_user_logged_in()) {
        $items .= '<li class="menu-item-has-children">#Bénévolat</a><ul class="sub-menu">';
        $items .= '<li><a href="' . esc_url(site_url('index.php/benevolat/calendrier')) . '">Calendrier</a></li>';
        $items .= '<li><a href="' . esc_url(site_url('index.php/benevolat/qui-est-deja-inscrit')) . '">Qui est déjà inscrit ?</a></li>';
        $items .= '<li><a href="' . esc_url(site_url('index.php/benevolat/modifier-mes-inscriptions')) . '">M inscrire</a></li>';
        $items .= '</ul></li>';
    }
    return $items;
}, 10, 2);

function benevolat_afficher_prochains_evenements_v2() {
    global $wpdb;

    $table_events = $wpdb->prefix . 'benevolat_events';
    $output = '';

    // Récupérer les événements publiés dont la fin est dans le futur
    $query = "
        SELECT e.id, e.name, e.start, e.end, d.photo
        FROM $table_events e
        LEFT JOIN  {$wpdb->prefix}event_description d ON d.event_id = e.id
        WHERE e.published = 1 AND e.end >= NOW()
        ORDER BY e.start ASC
        LIMIT 10
    ";

    $events = $wpdb->get_results($query);

    if (empty($events)) {
        return '<p>Aucun événement à venir.</p>';
    }

    // Construire l'affichage
    $output .= '<div class="tribe-events-widget-events-list">';
    foreach ($events as $event) {
        $jour = date_i18n('d', strtotime($event->start)); // Jour en chiffres
        $mois = date_i18n('M', strtotime($event->start)); // Mois abrégé
        $heure_debut = date_i18n('H:i', strtotime($event->start));
        $heure_fin = date_i18n('H:i', strtotime($event->end));

        $output .= '<div class="tribe-events-widget-events-list__event">';
        $output .= '<div class="tribe-events-widget-events-list__event-date-tag">';
        $output .= '<span class="tribe-events-widget-events-list__event-date-tag-daynum tribe-common-h2">' . esc_html($jour) . '</span>';
        $output .= '<span class="tribe-events-widget-events-list__event-date-tag-month tribe-common-h4--min-medium">' . esc_html($mois) . '</span>';
        $output .= '</div>';
        $output .= '<div class="tribe-events-widget-events-list__event-details">';

        if (!empty($event->photo)) {
            $output .= '<div class="tribe-events-widget-events-list__event-image" style="margin-bottom:8px;">'
                    . '<img src="' . esc_url($event->photo) . '" alt="' . esc_attr($event->name) . '" />'
                    . '</div>';
        }
        
        $output .= '<h3 class="tribe-events-widget-events-list__event-title">' . esc_html($event->name) . '</h3>';
        $output .= '<p class="tribe-events-widget-events-list__event-time">De ' . esc_html($heure_debut) . ' à ' . esc_html($heure_fin) . '</p>';
        $output .= '</div>';
        $output .= '</div>';
    }
    $output .= '</div>';

    return $output;
}
add_shortcode('prochain_evenement_publics_v2', 'benevolat_afficher_prochains_evenements_v2');

function benevolat_afficher_prochains_evenements() {
    global $wpdb;

    $table_events = $wpdb->prefix . 'benevolat_events';
    $output = '';

    // Récupérer les événements publiés dont la fin est dans le futur
    $query = "
        SELECT id, name, start, end
        FROM $table_events
        WHERE published = 1 AND end >= NOW()
        ORDER BY start ASC
        LIMIT 10
    ";

    $events = $wpdb->get_results($query);

    if (empty($events)) {
        return '<p>Aucun événement à venir.</p>';
    }

    // Construire l'affichage
    $output .= '<div class="tribe-events-widget-events-list">';
    foreach ($events as $event) {
        $jour = date_i18n('d', strtotime($event->start)); // Jour en chiffres
        $mois = date_i18n('M', strtotime($event->start)); // Mois abrégé
        $heure_debut = date_i18n('H:i', strtotime($event->start));
        $heure_fin = date_i18n('H:i', strtotime($event->end));

        $output .= '<div class="tribe-events-widget-events-list__event">';
        $output .= '<div class="tribe-events-widget-events-list__event-date-tag">';
        $output .= '<span class="tribe-events-widget-events-list__event-date-tag-daynum tribe-common-h2">' . esc_html($jour) . '</span>';
        $output .= '<span class="tribe-events-widget-events-list__event-date-tag-month tribe-common-h4--min-medium">' . esc_html($mois) . '</span>';
        $output .= '</div>';
        $output .= '<div class="tribe-events-widget-events-list__event-details">';
        $output .= '<h3 class="tribe-events-widget-events-list__event-title">' . esc_html($event->name) . '</h3>';
        $output .= '<p class="tribe-events-widget-events-list__event-time">De ' . esc_html($heure_debut) . ' à ' . esc_html($heure_fin) . '</p>';
        $output .= '</div>';
        $output .= '</div>';
    }
    $output .= '</div>';

    return $output;
}
add_shortcode('prochain_evenement_publics', 'benevolat_afficher_prochains_evenements');

function recap_evenement_public_css() {
    wp_enqueue_style(
        'recap_evenement_public_css',
        plugin_dir_url(__FILE__) . 'recap_evenement_public.css',
        array(),
        null
    );
}
add_action('wp_enqueue_scripts', 'recap_evenement_public_css');

/**
 * Pour les admin connectés à wordpress, il est possible d'inscrire un bénévole à un évènement
 */
// 

function benevolat_inscrire_benevole_page() {
    if (!current_user_can('manage_options')) {
        wp_die('Accès refusé');
    }

    global $wpdb;
    //  On accepte d'abord l'ID depuis le POST, sinon depuis l'URL
    $event_id = isset($_POST['event_id'])
    ? intval($_POST['event_id'])
    : intval($_GET['event_id'] ?? 0);

    if (!$event_id) {
        echo '<div class="notice notice-error"><p>Événement manquant.</p></div>';
        return;
    }

    $table_events = $wpdb->prefix . 'benevolat_events';
    $table_slots  = $wpdb->prefix . 'benevolat_slots';
    $table_regs   = $wpdb->prefix . 'benevolat_registrations';

    $event = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_events WHERE id = %d", $event_id));
    if (!$event) {
        echo '<div class="notice notice-error"><p>Événement introuvable.</p></div>';
        return;
    }

    // Récupère tous les créneaux de l'événement
    $slots = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM $table_slots WHERE event_id = %d ORDER BY start ASC",
        $event_id
    ));

    // Utilisateur sélectionné
    $selected_user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;

    // Enregistrement des réponses
    if (isset($_POST['save_registrations']) && $selected_user_id && !empty($slots)) {
        $statuses = $_POST['slot_status'] ?? [];

        foreach ($slots as $slot) {
            $slot_id = intval($slot->id);
            $status  = $statuses[$slot_id] ?? 'unknown';

            // Vérifie s'il existe déjà un enregistrement
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT id FROM $table_regs WHERE slot_id = %d AND user_id = %d",
                $slot_id,
                $selected_user_id
            ));

            if ($existing) {
                $wpdb->update(
                    $table_regs,
                    ['status' => $status],
                    ['id' => $existing->id]
                );
            } else {
                $wpdb->insert(
                    $table_regs,
                    [
                        'slot_id' => $slot_id,
                        'user_id' => $selected_user_id,
                        'status'  => $status,
                    ]
                );
            }
        }

        echo '<div class="notice notice-success"><p>Réponses enregistrées pour ce bénévole.</p></div>';
    }

    // Recharger les statuts pour l'utilisateur sélectionné
    $current_statuses = [];
    if ($selected_user_id && !empty($slots)) {
        $regs = $wpdb->get_results($wpdb->prepare(
            "SELECT slot_id, status FROM $table_regs WHERE user_id = %d AND slot_id IN (" .
                implode(',', array_map('intval', wp_list_pluck($slots, 'id'))) .
            ")",
            $selected_user_id
        ));
        foreach ($regs as $reg) {
            $current_statuses[$reg->slot_id] = $reg->status;
        }
    }

    // Liste des utilisateurs
    $users = get_users();

    // Récupérer tous les événements pour alimenter le select
    $all_events = $wpdb->get_results(
        "SELECT id, name, start FROM $table_events ORDER BY start DESC"
    );

    echo '<div class="wrap">';
    echo '<h1>Inscrire un bénévole</h1>';

    // On poste sur la même page
    echo '<form method="post">';

    // ---------- Sélection de l'évènement ----------
    echo '<p><label><strong>Évènement :</strong> ';
    echo '<select name="event_id">';

    if (!empty($all_events)) {
        foreach ($all_events as $ev) {
            $selected_ev = selected($event_id, $ev->id, false);
            $label       = $ev->name . ' (' . date_i18n('d/m/Y H:i', strtotime($ev->start)) . ')';
            echo '<option value="' . esc_attr($ev->id) . '" ' . $selected_ev . '>' . esc_html($label) . '</option>';
        }
    }
    echo '</select> ';
    echo '<button type="submit" name="change_event" class="button button-secondary">Changer d\'évènement</button>';
    echo '</label></p>';

    // ---------- Sélection du bénévole ----------
    echo '<p><label><strong>Bénévole :</strong> ';
    echo '<select name="user_id">';
    echo '<option value="0">-- Choisir un utilisateur --</option>';
    foreach ($users as $user) {
        $selected = selected($selected_user_id, $user->ID, false);
        echo '<option value="' . esc_attr($user->ID) . '" ' . $selected . '>' . esc_html($user->display_name) . '</option>';
    }
    echo '</select></label>';

    // Bouton pour valider la sélection du bénévole
    echo '<button type="submit" name="choose_user" class="button button-secondary">Sélectionner / changer le bénévole</button></p>';

    if (!empty($slots) && $selected_user_id) {
        echo '<table class="widefat" style="max-width:600px;">';
        echo '<thead><tr><th>Créneau</th><th>Statut</th></tr></thead><tbody>';

        $status_labels = [
            'unknown'   => '❓ Non répondu',
            'confirmed' => '🟢 Confirmé',
            'optional'  => '🟡 Optionnel',
            'declined'  => '🔴 Refusé',
        ];

        foreach ($slots as $slot) {
            $start = date_i18n('d/m/Y H:i', strtotime($slot->start));
            $end   = date_i18n('H:i', strtotime($slot->end));
            $slot_id = intval($slot->id);
            $current = $current_statuses[$slot_id] ?? 'unknown';

            echo '<tr>';
            echo '<td>' . esc_html($start . ' - ' . $end) . '</td>';
            echo '<td><select name="slot_status[' . $slot_id . ']">';
            foreach ($status_labels as $value => $label) {
                $sel = selected($current, $value, false);
                echo '<option value="' . esc_attr($value) . '" ' . $sel . '>' . esc_html($label) . '</option>';
            }
            echo '</select></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '<p><button type="submit" name="save_registrations" class="button button-primary">Enregistrer</button></p>';
    } elseif (!empty($slots) && !$selected_user_id) {
        echo '<p>Choisissez d’abord un évènement, puis un bénévole et cliquez sur "Enregistrer" pour enregistrer sa participation.</p>';
    } else {
        echo '<p>Aucun créneau pour cet événement.</p>';
    }

    echo '</form>';
    echo '</div>';
}

?>
