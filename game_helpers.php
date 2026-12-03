<?php

// Validate game ID
function game_id()
{
    $id = filter_var(
        $_GET['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if (!$id) {
        fail('Invalid game ID');
    }

    return $id;
}

// Retrieve an individual game
function get_game($id)
{
    global $db;

    $stmt = $db->prepare(
        'SELECT * FROM videogames WHERE game_id = ?'
    );

    $stmt->execute([$id]);

    return $stmt->fetch() ?: fail('Game not found', 404);
}

// Advanced search using multiple criteria
function search_games($source)
{
    global $db;

    $where = [];
    $args = [];

    $name = input_filter($source, 'name');
    $year = input_filter($source, 'year');
    $rating = input_filter($source, 'rating');

    // Search by game name
    if ($name !== '') {
        $where[] = "game_name LIKE ? ESCAPE '!'";

        $args[] = '%' . str_replace(
            ['!', '%', '_'],
            ['!!', '!%', '!_'],
            $name
        ) . '%';
    }

    // Search by release year
    if ($year !== '') {
        if (!preg_match('/^[0-9]{4}$/D', $year)) {
            return [];
        }

        $where[] = 'YEAR(released_date) = ?';
        $args[] = $year;
    }

    // Search by minimum rating
    if ($rating !== '') {
        if (!preg_match('/^(10|[0-9])$/D', $rating)) {
            return [];
        }

        $where[] = 'rating >= ?';
        $args[] = $rating;
    }

    // Build search query
    $sql = 'SELECT * FROM videogames';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY game_name, game_id';

    // Execute prepared statement
    $stmt = $db->prepare($sql);
    $stmt->execute($args);

    return $stmt->fetchAll();
}

// Handle adding and editing games
function game_form($id = null)
{
    global $db;

    $game = $id ? get_game($id) : [];
    $error = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        // Validate CSRF token
        csrf();

        // Filter submitted form values
        foreach (
            [
                'game_name',
                'game_description',
                'released_date',
                'rating'
            ] as $key
        ) {
            $game[$key] = input_filter($_POST, $key);
        }

        // Validate release date
        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $game['released_date']
        );

        // Validate submitted information
        if (
            $game['game_name'] === '' ||
            strlen($game['game_name']) > 255 ||
            $game['game_description'] === '' ||
            strlen($game['game_description']) > 10000 ||
            !$date ||
            $date->format('Y-m-d') !== $game['released_date'] ||
            !preg_match('/^(10|[0-9])$/D', $game['rating'])
        ) {
            $error = 'Enter a name, description, valid date and whole-number rating from 0 to 10.';

        } else {

            // Prepare database values
            $args = [
                $game['game_name'],
                $game['game_description'],
                $game['released_date'],
                $game['rating']
            ];

            if ($id) {

                // Update an existing game
                $args[] = $id;

                $sql = 'UPDATE videogames
                        SET game_name = ?,
                            game_description = ?,
                            released_date = ?,
                            rating = ?
                        WHERE game_id = ?';

            } else {

                // Insert a new game
                $sql = 'INSERT INTO videogames
                        (
                            game_name,
                            game_description,
                            released_date,
                            rating
                        )
                        VALUES (?, ?, ?, ?)';
            }

            // Execute the database operation
            $stmt = $db->prepare($sql);
            $stmt->execute($args);

            // Redirect to the games list
            redirect('list-games.php');
        }
    }

    // Render the Twig form
    render('game_form.twig', [
        'game' => $game,
        'error' => $error,
        'editing' => (bool) $id
    ]);
}