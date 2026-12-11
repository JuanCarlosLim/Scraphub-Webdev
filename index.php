<?php
// Start the session first so we can check if the user is logged in
session_start();

// Kick guests back to landing.php if there is no active session email
if (!isset($_SESSION['user_email']) || $_SESSION['user_email'] == '') {
  header('Location: landing.php');
  exit;
}

$userName = $_SESSION['user_name'];
$userEmail = strtolower(trim($_SESSION['user_email']));

// Put admin PUP webmail(s) here so eligible accounts can use Admin View
$adminEmails = [
  'admin@iskolarngbayan.pup.edu.ph',
  'juancarlosilim@iskolarngbayan.pup.edu.ph',
  'userexample@iskolarngbayan.pup.edu.ph'
];
$isAdminAccount = in_array($userEmail, $adminEmails, true);

// Allow login/form or query param to pick 'student' or 'admin' for admin-eligible accounts
if ($isAdminAccount) {
  if (isset($_POST['role_mode']) && in_array($_POST['role_mode'], ['student', 'admin'], true)) {
    $_SESSION['role_mode'] = $_POST['role_mode'];
  } elseif (isset($_GET['switch_mode']) && in_array($_GET['switch_mode'], ['student', 'admin'], true)) {
    $_SESSION['role_mode'] = $_GET['switch_mode'];
  } elseif (!isset($_SESSION['role_mode']) || !in_array($_SESSION['role_mode'], ['student', 'admin'], true)) {
    $_SESSION['role_mode'] = 'admin';
  }
} else {
  $_SESSION['role_mode'] = 'student';
}

$isAdmin = $isAdminAccount && ($_SESSION['role_mode'] === 'admin');

// Handle logout or declining community guidelines cleanly
if (isset($_GET['action']) && ($_GET['action'] == 'logout' || $_GET['action'] == 'decline_guidelines')) {
  unset($_SESSION['role_mode']);
  session_destroy();
  header('Location: landing.php');
  exit;
}

// Whitelist allowed pages so random ?page= values fall back safely to marketplace
$page = isset($_GET['page']) ? $_GET['page'] : 'marketplace';
$allowedPages = ['marketplace', 'post', 'edit', 'locker', 'details', 'settings', 'profile', 'admin'];
if (!in_array($page, $allowedPages)) {
  $page = 'marketplace';
}
// Double check admin access so non-admins or accounts in Student View cannot open ?page=admin directly
if ($page == 'admin' && !$isAdmin) {
  $page = 'marketplace';
}

// Dropdown and filter options used across forms and sidebars
$listingTypes = [
  'For Trade',
  'Budget Sell',
  'Freebie'
];

$presetTags = [
  'Illustration Board',
  'Acrylic / Paint',
  'Foam / Sintra',
  'Wood / Plywood',
  'Breadboard Parts',
  'RJ45 / Ethernet',
  'Cables / Wires',
  'Slightly Used',
  'Brand New'
];

$meetupSpots = [
  'PUP Main Building',
  'Charlie del Rosario Bldg (CDR)',
  'CEA / Engineering Bldg.',
  'COC / Communication Bldg.',
  'PUP Lagoon',
  'Other / Flexible on Campus'
];

$moderationReasons = [
  'Off-topic / Not a scrap material',
  'Spam / Troll / Misleading post',
  'Inappropriate content or guidelines violation',
  'Duplicate or invalid listing'
];

// JSON storage paths and upload folders
$dataFile = __DIR__ . '/listings.json';
$usersFile = __DIR__ . '/users.json';
$reportsFile = __DIR__ . '/reports.json';
$supportFile = __DIR__ . '/support.json';
$uploadDir = __DIR__ . '/uploads/';
$avatarDir = __DIR__ . '/uploads/avatars/';

// Create upload folders on the fly if they do not exist yet
if (!is_dir($uploadDir)) {
  mkdir($uploadDir, 0755, true);
}
if (!is_dir($avatarDir)) {
  mkdir($avatarDir, 0755, true);
}

// Helper to read JSON files safely and return an array
function readJsonData($path) {
  if (!file_exists($path)) {
    return [];
  }
  $decoded = json_decode(file_get_contents($path), true);
  return is_array($decoded) ? $decoded : [];
}

// Helper to write pretty JSON back to disk
function writeJsonData($path, $data) {
  file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

// Collect only existing image files so broken paths do not show up
function getItemImages($item) {
  $validImages = [];
  if (isset($item['images']) && is_array($item['images'])) {
    foreach ($item['images'] as $img) {
      if ($img != '' && file_exists(__DIR__ . '/' . $img)) {
        $validImages[] = $img;
      }
    }
  } elseif (isset($item['image']) && $item['image'] != '' && file_exists(__DIR__ . '/' . $item['image'])) {
    $validImages[] = $item['image'];
  }
  return $validImages;
}

// Clean up program names (like stripping section numbers) so program filters stay consistent
function normalizeProgramName($rawCourse) {
  $clean = trim((string)$rawCourse);
  if ($clean == '') {
    return '';
  }

  $clean = preg_replace('/\s+\d+\s*-\s*\d+$/i', '', $clean);
  $clean = trim($clean);

  if (strcasecmp($clean, 'BFA 2-1') == 0) {
    return '';
  }

  $map = [
    'bsit' => 'BSIT',
    'bs information technology' => 'BSIT',
    'bs arch' => 'BS Arch',
    'bs architecture' => 'BS Arch',
    'bsece' => 'BSECE',
    'bs electronics engineering' => 'BSECE',
    'bfa' => 'BFA',
    'bacr' => 'BACR',
    'ba communication research' => 'BACR',
    'bsba' => 'BSBA',
    'bsba mm' => 'BSBA'
  ];

  $key = strtolower($clean);
  return $map[$key] ?? $clean;
}

// Lock editing once a transaction is done or already rated
function isPostLockedFromEdit($item) {
  if (!is_array($item)) {
    return false;
  }
  $hasRating = isset($item['buyer_rating']) && is_numeric($item['buyer_rating']) && (int)$item['buyer_rating'] >= 1;
  return !empty($item['transaction_done']) || $hasRating || (($item['status'] ?? '') === 'Transaction Done');
}

// Normalize user profile fields so missing keys do not cause warnings
function getProfileData($users, $email, $fallbackName = 'PUP Student') {
  $key = strtolower(trim($email));
  $u = isset($users[$key]) && is_array($users[$key]) ? $users[$key] : [];
  $contactsArr = (isset($u['contacts']) && is_array($u['contacts'])) ? $u['contacts'] : [];
  $ratingLog = (isset($u['rating_log']) && is_array($u['rating_log'])) ? $u['rating_log'] : [];

  return [
    'email' => $key,
    'username' => (isset($u['username']) && $u['username'] != '') ? $u['username'] : $fallbackName,
    'course' => isset($u['course']) ? trim($u['course']) : '',
    'avatar' => isset($u['avatar']) ? $u['avatar'] : '',
    'facebook' => isset($u['facebook']) ? $u['facebook'] : ($contactsArr['facebook'] ?? ''),
    'discord' => isset($u['discord']) ? $u['discord'] : ($contactsArr['discord'] ?? ''),
    'instagram' => isset($u['instagram']) ? $u['instagram'] : ($contactsArr['instagram'] ?? ''),
    'other_platform' => isset($u['other_platform']) ? trim($u['other_platform']) : '',
    'other_handle' => isset($u['other_handle']) ? trim($u['other_handle']) : '',
    'rating_log' => $ratingLog,
    'suspended' => !empty($u['suspended']),
    'guidelines_accepted' => !empty($u['guidelines_accepted']),
    'guidelines_accepted_at' => $u['guidelines_accepted_at'] ?? ''
  ];
}

// Save a buyer's 1 to 5 star rating into the seller's profile log
function recordSellerRating($usersFilePath, $sellerEmail, $itemId, $ratingVal) {
  $sellerKey = strtolower(trim((string)$sellerEmail));
  $itemKey = trim((string)$itemId);
  $score = (int)$ratingVal;
  if ($sellerKey === '' || $itemKey === '' || $score < 1 || $score > 5) {
    return;
  }

  $usersData = readJsonData($usersFilePath);
  $prof = getProfileData($usersData, $sellerKey, $sellerKey);
  $log = is_array($prof['rating_log']) ? $prof['rating_log'] : [];

  $log[$itemKey] = $score;
  $prof['rating_log'] = $log;
  $usersData[$sellerKey] = $prof;
  writeJsonData($usersFilePath, $usersData);
}

// Compute average star rating and review count for a seller
function getSellerRatingSummary($users, $listings, $sellerEmail) {
  $target = strtolower(trim((string)$sellerEmail));
  $scoresByItem = [];

  if (isset($users[$target]) && is_array($users[$target])) {
    $prof = getProfileData($users, $target, $target);
    foreach ($prof['rating_log'] as $itemKey => $val) {
      if (is_numeric($val) && (int)$val >= 1 && (int)$val <= 5) {
        $scoresByItem[(string)$itemKey] = (int)$val;
      }
    }
  }

  foreach ($listings as $item) {
    if (strtolower(trim((string)($item['owner_email'] ?? ''))) === $target) {
      $itemKey = (string)($item['id'] ?? '');
      if ($itemKey !== '' && !isset($scoresByItem[$itemKey])) {
        if (isset($item['buyer_rating']) && is_numeric($item['buyer_rating'])) {
          $val = (int)$item['buyer_rating'];
          if ($val >= 1 && $val <= 5) {
            $scoresByItem[$itemKey] = $val;
          }
        }
      }
    }
  }

  $vals = array_values($scoresByItem);
  $count = count($vals);
  $avg = $count > 0 ? round(array_sum($vals) / $count, 1) : 0.0;
  return ['avg' => $avg, 'count' => $count];
}

// Render gold/muted stars plus the numeric average and review count
function renderStarsHtml($avg, $count) {
  $rounded = (int)round((float)$avg);
  $html = '<span class="star-rating" title="' . htmlspecialchars((string)$avg) . ' out of 5 stars">';
  for ($i = 1; $i <= 5; $i++) {
    if ($i <= $rounded) {
      $html .= '<span class="star-gold">&#9733;</span>';
    } else {
      $html .= '<span class="star-muted">&#9733;</span>';
    }
  }
  if ($count > 0) {
    $html .= '<span class="rating-meta">' . htmlspecialchars(number_format((float)$avg, 1)) . ' (' . (int)$count . ')</span>';
  } else {
    $html .= '<span class="rating-meta">No ratings yet</span>';
  }
  $html .= '</span>';
  return $html;
}

// Pull the first number out of an offer string (like "PHP 75") for price sorting
function parseOfferPrice($offerText) {
  if (preg_match('/(\d+(?:\.\d+)?)/', (string)$offerText, $matches)) {
    return (float)$matches[1];
  }
  return 0.0;
}

// Turn a timestamp into a human-friendly relative time label
function formatPostTime($createdAt) {
  if (empty($createdAt)) {
    return 'Earlier post';
  }
  $ts = is_numeric($createdAt) ? (int)$createdAt : strtotime((string)$createdAt);
  if (!$ts) {
    return htmlspecialchars((string)$createdAt);
  }
  $diff = time() - $ts;
  if ($diff < 60) {
    return 'Just now';
  }
  if ($diff < 3600) {
    $mins = floor($diff / 60);
    return $mins . ($mins == 1 ? ' min ago' : ' mins ago');
  }
  if ($diff < 86400) {
    $hrs = floor($diff / 3600);
    return $hrs . ($hrs == 1 ? ' hr ago' : ' hrs ago');
  }
  if ($diff < 604800) {
    $days = floor($diff / 86400);
    return $days . ($days == 1 ? ' day ago' : ' days ago');
  }
  return date('M j, Y', $ts);
}

// Load current data from the JSON files
$listings = readJsonData($dataFile);
$users = readJsonData($usersFile);
$reports = readJsonData($reportsFile);
$supportMsgs = readJsonData($supportFile);

// Make sure the logged-in user has an entry in users.json
$usersChanged = false;
if (!isset($users[$userEmail])) {
  $users[$userEmail] = getProfileData($users, $userEmail, $userName);
  if (in_array($userEmail, ['juancarlosilim@iskolarngbayan.pup.edu.ph', 'userexample@iskolarngbayan.pup.edu.ph'], true)) {
    $users[$userEmail]['guidelines_accepted'] = true;
    $users[$userEmail]['guidelines_accepted_at'] = date('Y-m-d H:i:s');
  }
  $usersChanged = true;
} else {
  if (in_array($userEmail, ['juancarlosilim@iskolarngbayan.pup.edu.ph', 'userexample@iskolarngbayan.pup.edu.ph'], true) && empty($users[$userEmail]['guidelines_accepted'])) {
    $users[$userEmail]['guidelines_accepted'] = true;
    $users[$userEmail]['guidelines_accepted_at'] = date('Y-m-d H:i:s');
    $usersChanged = true;
  }
  $userName = $users[$userEmail]['username'] ?: $userName;
  $_SESSION['user_name'] = $userName;
}
if ($usersChanged) {
  writeJsonData($usersFile, $users);
}

$currentUser = getProfileData($users, $userEmail, $userName);

$notice = '';
$error = '';

// Handle form submissions (POST requests)
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  $action = isset($_POST['action']) ? $_POST['action'] : '';

  // Accept community guidelines for the current user
  if ($action == 'accept_guidelines') {
    $currentUser['guidelines_accepted'] = true;
    $currentUser['guidelines_accepted_at'] = date('Y-m-d H:i:s');
    $users[$userEmail] = $currentUser;
    writeJsonData($usersFile, $users);
    $notice = 'Community Guidelines accepted. Welcome to ScrapHub!';
  } elseif ($currentUser['suspended'] && in_array($action, ['create_post', 'update_post', 'claim_item', 'unclaim_item', 'reopen_post', 'mark_transaction_done', 'submit_rating', 'delete_history_item'])) {
    $error = 'Your account is currently suspended by website moderators.';
  } else {

    // Create a new post or update an existing one
    if ($action == 'create_post' || $action == 'update_post') {
      $isEdit = ($action == 'update_post');
      $editId = $isEdit ? ($_POST['item_id'] ?? '') : '';

      if (!$isEdit && empty($currentUser['guidelines_accepted'])) {
        $error = 'Please read and accept the Community Guidelines before posting a listing.';
        $page = 'post';
      } elseif ($isEdit) {
        foreach ($listings as $chkItem) {
          if ($chkItem['id'] == $editId && strtolower($chkItem['owner_email'] ?? '') == $userEmail) {
            if (!empty($chkItem['hidden_by_admin'])) {
              $error = 'This listing was removed by an admin and cannot be edited while hidden.';
              $page = 'locker';
            } elseif (isPostLockedFromEdit($chkItem)) {
              $error = 'This listing has already completed its transaction or review and can no longer be edited.';
              $page = 'locker';
            }
            break;
          }
        }
      }

      if ($error == '') {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $type = trim($_POST['type'] ?? '');
        $offer = trim($_POST['offer'] ?? '');
        $meetupSpot = trim($_POST['meetup_spot'] ?? '');
        $postedBy = trim($_POST['posted_by'] ?? '');
        $selectedTags = isset($_POST['tags']) && is_array($_POST['tags'])
          ? array_values(array_unique(array_filter(array_map('trim', $_POST['tags']), function ($t) {
              return $t !== '';
            })))
          : [];

        $removedImages = ($isEdit && isset($_POST['remove_images']) && is_array($_POST['remove_images']))
          ? array_values(array_unique(array_filter(array_map('trim', $_POST['remove_images']), function ($p) {
              return $p !== '';
            })))
          : [];

        $existingKeptImgs = [];
        if ($isEdit) {
          foreach ($listings as $chkEditItem) {
            if ($chkEditItem['id'] == $editId && strtolower($chkEditItem['owner_email'] ?? '') == $userEmail) {
              $existingKeptImgs = array_values(array_diff(getItemImages($chkEditItem), $removedImages));
              break;
            }
          }
        }

        $uploadedImages = [];
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $hasInvalidFile = false;
        $hasAnyUploadedFile = false;

        if (isset($_FILES['item_images']) && is_array($_FILES['item_images']['name'])) {
          $fileCount = count($_FILES['item_images']['name']);
          for ($i = 0; $i < $fileCount; $i++) {
            if ($_FILES['item_images']['error'][$i] == UPLOAD_ERR_NO_FILE) {
              continue;
            }
            $hasAnyUploadedFile = true;
            if ($_FILES['item_images']['error'][$i] != UPLOAD_ERR_OK) {
              $hasInvalidFile = true;
              $error = 'One of the files failed to upload. Please try again.';
              break;
            }

            $tmpName = $_FILES['item_images']['tmp_name'][$i];
            $ext = strtolower(pathinfo($_FILES['item_images']['name'][$i], PATHINFO_EXTENSION));
            $imgInfo = @getimagesize($tmpName);

            if (!in_array($ext, $allowedExt) || $imgInfo === false) {
              $hasInvalidFile = true;
              $error = 'Invalid file type detected. Only JPG, PNG, WEBP, and GIF images are allowed.';
              break;
            }
          }

          if (!$hasInvalidFile) {
            for ($i = 0; $i < $fileCount; $i++) {
              if ($_FILES['item_images']['error'][$i] == UPLOAD_ERR_OK) {
                $tmpName = $_FILES['item_images']['tmp_name'][$i];
                $ext = strtolower(pathinfo($_FILES['item_images']['name'][$i], PATHINFO_EXTENSION));
                $fileName = uniqid('scrap_') . '_' . $i . '.' . $ext;
                $targetPath = $uploadDir . $fileName;
                if (move_uploaded_file($tmpName, $targetPath)) {
                  $uploadedImages[] = 'uploads/' . $fileName;
                }
              }
            }
          }
        }

        if ($error == '') {
          $totalPhotosAfterSave = $isEdit ? (count($existingKeptImgs) + count($uploadedImages)) : count($uploadedImages);

          if ($totalPhotosAfterSave === 0) {
            $error = $isEdit
              ? 'Your listing must have at least one photo before saving changes.'
              : 'Please upload at least one photo of your scrap material before publishing.';
          } elseif ($title == '') {
            $error = 'Please enter an item title.';
          } elseif ($type == '' || !in_array($type, $listingTypes)) {
            $error = 'Please select a valid listing type.';
          } elseif ($type != 'Freebie' && $offer == '') {
            $error = ($type == 'Budget Sell')
              ? 'Please enter a price or swap note for your Budget Sell listing.'
              : 'Please enter a trade offer for your For Trade listing.';
          } elseif ($meetupSpot == '') {
            $error = 'Please select a campus meetup spot.';
          } elseif ($postedBy == '') {
            $error = 'Please enter who is posting this listing.';
          } elseif (!$isEdit && count($selectedTags) === 0) {
            $error = 'Please select or add at least one tag.';
          }
        }

        if ($offer == '') {
          $offer = ($type == 'Freebie') ? 'Free for campus pickup' : 'Message for details';
        }

        if ($error == '') {
          if (!$isEdit) {
            $newItem = [
              'id' => uniqid('item_'),
              'title' => $title,
              'description' => $description,
              'type' => $type,
              'offer' => $offer,
              'meetup_spot' => $meetupSpot,
              'tags' => $selectedTags,
              'status' => 'Available',
              'posted_by' => $postedBy,
              'owner_email' => $userEmail,
              'claimed_by' => '',
              'transaction_done' => false,
              'buyer_rating' => null,
              'hidden_from_buyer_history' => false,
              'hidden_by_admin' => false,
              'moderation_reason' => '',
              'moderated_at' => null,
              'created_at' => time(),
              'images' => $uploadedImages
            ];

            array_unshift($listings, $newItem);
            writeJsonData($dataFile, $listings);
            $notice = 'Your scrap post is now live on the Marketplace!';
            $page = 'marketplace';
          } else {
            $foundAndUpdated = false;
            foreach ($listings as $idx => $existingItem) {
              if ($existingItem['id'] == $editId && strtolower($existingItem['owner_email'] ?? '') == $userEmail) {
                $currentImgs = getItemImages($existingItem);
                $keptImgs = array_values(array_diff($currentImgs, $removedImages));
                $mergedImgs = array_values(array_unique(array_merge($keptImgs, $uploadedImages)));

                foreach ($removedImages as $delImg) {
                  $fullPath = __DIR__ . '/' . $delImg;
                  if (basename($delImg) != 'sample.png' && file_exists($fullPath)) {
                    @unlink($fullPath);
                  }
                }

                $listings[$idx]['title'] = $title;
                $listings[$idx]['description'] = $description;
                $listings[$idx]['type'] = $type;
                $listings[$idx]['offer'] = $offer;
                $listings[$idx]['meetup_spot'] = $meetupSpot;
                $listings[$idx]['posted_by'] = $postedBy;
                $listings[$idx]['tags'] = count($selectedTags) > 0 ? $selectedTags : ($existingItem['tags'] ?? []);
                $listings[$idx]['images'] = $mergedImgs;
                if (empty($listings[$idx]['created_at'])) {
                  $listings[$idx]['created_at'] = time();
                }
                $foundAndUpdated = true;
                break;
              }
            }
            if ($foundAndUpdated) {
              writeJsonData($dataFile, $listings);
              $notice = 'Listing updated in your locker.';
              $page = 'locker';
            } else {
              $error = 'Unable to update listing.';
              $page = 'locker';
            }
          }
        } else {
          $page = $isEdit ? 'edit' : 'post';
        }
      }
    }

    // Claim an available non-hidden item (users cannot claim their own post)
    if ($action == 'claim_item') {
      $itemId = $_POST['item_id'];
      $claimedNow = false;
      foreach ($listings as $index => $item) {
        if ($item['id'] == $itemId) {
          if (!empty($item['hidden_by_admin'])) {
            $error = 'This item has been removed by an admin and is no longer available.';
          } elseif (strtolower($item['owner_email'] ?? '') == $userEmail) {
            $error = 'You cannot claim your own post.';
          } elseif (($item['status'] ?? 'Available') != 'Available') {
            $error = 'This item has already been claimed or is no longer available.';
          } else {
            $listings[$index]['status'] = 'Claimed';
            $listings[$index]['claimed_by'] = $userEmail;
            $listings[$index]['transaction_done'] = false;
            $listings[$index]['buyer_rating'] = null;
            $listings[$index]['hidden_from_buyer_history'] = false;
            $claimedNow = true;
          }
          break;
        }
      }
      if ($claimedNow) {
        writeJsonData($dataFile, $listings);
        $notice = 'Item marked as Claimed. Coordinate with the seller and wait for transaction completion.';
      }

      if (isset($_POST['return_to']) && $_POST['return_to'] == 'details') {
        header('Location: index.php?page=details&id=' . urlencode($itemId));
        exit;
      }
      $page = 'marketplace';
    }

    // Release a claim before the transaction is marked done
    if ($action == 'unclaim_item') {
      $itemId = $_POST['item_id'];
      $unclaimedNow = false;
      foreach ($listings as $index => $item) {
        if ($item['id'] == $itemId && strtolower($item['claimed_by'] ?? '') == $userEmail) {
          if (!empty($item['transaction_done'])) {
            $error = 'Cannot unclaim an item after the transaction is marked done.';
            break;
          }
          $listings[$index]['status'] = 'Available';
          $listings[$index]['claimed_by'] = '';
          $listings[$index]['transaction_done'] = false;
          $listings[$index]['buyer_rating'] = null;
          $listings[$index]['hidden_from_buyer_history'] = false;
          $unclaimedNow = true;
          break;
        }
      }
      if ($unclaimedNow) {
        writeJsonData($dataFile, $listings);
        $notice = 'Claim released. The item is Available again.';
      } elseif ($error == '') {
        $error = 'Unable to release claim for this item.';
      }

      if (isset($_POST['return_to']) && $_POST['return_to'] == 'details') {
        header('Location: index.php?page=details&id=' . urlencode($itemId));
        exit;
      }
      $page = 'locker';
    }

    // Seller reopens a claimed, unfinished post back to Available
    if ($action == 'reopen_post') {
      $itemId = $_POST['item_id'] ?? '';
      $reopenedNow = false;

      foreach ($listings as $index => $item) {
        if ($item['id'] == $itemId && strtolower($item['owner_email'] ?? '') == $userEmail) {
          if (!empty($item['hidden_by_admin'])) {
            $error = 'Hidden listings cannot be reopened.';
            break;
          }
          if (!empty($item['transaction_done']) || (($item['status'] ?? '') !== 'Claimed')) {
            $error = 'Only active, unfinished claimed posts can be reopened.';
            break;
          }

          $listings[$index]['status'] = 'Available';
          $listings[$index]['claimed_by'] = '';
          $listings[$index]['transaction_done'] = false;
          $listings[$index]['buyer_rating'] = null;
          $listings[$index]['hidden_from_buyer_history'] = false;
          $reopenedNow = true;
          break;
        }
      }

      if ($reopenedNow) {
        writeJsonData($dataFile, $listings);
        $notice = 'Post reopened and returned to Available on the Marketplace.';
      } elseif ($error == '') {
        $error = 'Unable to reopen this post.';
      }
      $page = 'locker';
    }

    // Seller marks a claimed item as done so the buyer can leave a rating
    if ($action == 'mark_transaction_done') {
      $itemId = $_POST['item_id'] ?? '';
      $markedDone = false;
      foreach ($listings as $index => $item) {
        if ($item['id'] == $itemId && strtolower($item['owner_email'] ?? '') == $userEmail) {
          if (($item['status'] ?? '') == 'Claimed' && !empty($item['claimed_by'])) {
            $listings[$index]['status'] = 'Transaction Done';
            $listings[$index]['transaction_done'] = true;
            $markedDone = true;
          }
          break;
        }
      }
      if ($markedDone) {
        writeJsonData($dataFile, $listings);
        $notice = 'Transaction marked as done. The buyer now has a pending review prompt in My Locker.';
      } else {
        $error = 'Unable to mark transaction done.';
      }
      $page = 'locker';
    }

    // Buyer submits a 1 to 5 star review after transaction_done is true
    if ($action == 'submit_rating') {
      $itemId = $_POST['item_id'] ?? '';
      $ratingVal = (int)($_POST['rating'] ?? 0);
      if ($ratingVal < 1 || $ratingVal > 5) {
        $error = 'Please select a star rating from 1 to 5.';
      } else {
        $savedRating = false;
        $ratedSellerEmail = '';
        foreach ($listings as $index => $item) {
          if ($item['id'] == $itemId && strtolower($item['claimed_by'] ?? '') == $userEmail && !empty($item['transaction_done'])) {
            $listings[$index]['buyer_rating'] = $ratingVal;
            $ratedSellerEmail = strtolower(trim((string)($item['owner_email'] ?? '')));
            $savedRating = true;
            break;
          }
        }
        if ($savedRating) {
          writeJsonData($dataFile, $listings);
          if ($ratedSellerEmail !== '') {
            recordSellerRating($usersFile, $ratedSellerEmail, $itemId, $ratingVal);
            $users = readJsonData($usersFile);
            $currentUser = getProfileData($users, $userEmail, $userName);
          }
          $notice = 'Rating submitted! You can now remove this listing from your Claimed by Me history if you wish.';
        } else {
          $error = 'Rating can only be submitted after the seller marks the transaction done.';
        }
      }
      $page = 'locker';
    }

    // Hide a reviewed item from the buyer's Claimed by Me list without wiping seller rating history
    if ($action == 'delete_history_item') {
      $itemId = $_POST['item_id'] ?? '';
      $removedFromHistory = false;
      foreach ($listings as $index => $item) {
        if ($item['id'] == $itemId && strtolower($item['claimed_by'] ?? '') == $userEmail) {
          if (isset($item['buyer_rating']) && is_numeric($item['buyer_rating']) && (int)$item['buyer_rating'] >= 1) {
            $listings[$index]['hidden_from_buyer_history'] = true;
            $removedFromHistory = true;
          }
          break;
        }
      }
      if ($removedFromHistory) {
        writeJsonData($dataFile, $listings);
        $notice = 'Listing removed from your Claimed by Me history.';
      } else {
        $error = 'Please complete your review first before removing this item from history.';
      }
      $page = 'locker';
    }

    // Toggle between Available and Claimed for non-completed posts
    if ($action == 'toggle_status') {
      $itemId = $_POST['item_id'];
      foreach ($listings as $index => $item) {
        if ($item['id'] == $itemId && strtolower($item['owner_email'] ?? '') == $userEmail) {
          if (!empty($item['hidden_by_admin'])) {
            $error = 'Hidden listings cannot have their status changed.';
            break;
          }
          if (isPostLockedFromEdit($item)) {
            $error = 'Completed transactions cannot have their status toggled back.';
            break;
          }
          $isNowAvailable = ($item['status'] != 'Available');
          $listings[$index]['status'] = $isNowAvailable ? 'Available' : 'Claimed';
          if ($isNowAvailable) {
            $listings[$index]['claimed_by'] = '';
            $listings[$index]['transaction_done'] = false;
          }
        }
      }
      if ($error == '') {
        writeJsonData($dataFile, $listings);
        $notice = 'Listing status updated in your locker.';
      }
      $page = 'locker';
    }

    // Delete a listing and clean up its uploaded image files
    if ($action == 'delete_item') {
      $itemId = $_POST['item_id'];
      $updatedListings = [];
      foreach ($listings as $item) {
        if ($item['id'] == $itemId && strtolower($item['owner_email'] ?? '') == $userEmail) {
          if (isset($item['buyer_rating']) && is_numeric($item['buyer_rating']) && (int)$item['buyer_rating'] >= 1) {
            recordSellerRating($usersFile, $item['owner_email'] ?? $userEmail, $item['id'], (int)$item['buyer_rating']);
          }
          $imgs = getItemImages($item);
          foreach ($imgs as $imgPath) {
            $fullPath = __DIR__ . '/' . $imgPath;
            if (basename($imgPath) != 'sample.png' && file_exists($fullPath)) {
              unlink($fullPath);
            }
          }
        } else {
          $updatedListings[] = $item;
        }
      }
      $listings = $updatedListings;
      $users = readJsonData($usersFile);
      $currentUser = getProfileData($users, $userEmail, $userName);
      writeJsonData($dataFile, $listings);
      $notice = 'Post removed from ScrapHub.';
      $page = 'locker';
    }

    // Update user profile, avatar, program, and contact handles
    if ($action == 'update_settings') {
      $newUsername = trim($_POST['username'] ?? '');
      $newCourse = normalizeProgramName($_POST['course'] ?? '');
      $newFacebook = trim($_POST['facebook'] ?? '');
      $newDiscord = trim($_POST['discord'] ?? '');
      $newInstagram = trim($_POST['instagram'] ?? '');
      $newOtherPlatform = trim($_POST['other_platform'] ?? '');
      $newOtherHandle = trim($_POST['other_handle'] ?? '');

      if ($newUsername == '') {
        $error = 'Username cannot be empty.';
      } else {
        $profile = getProfileData($users, $userEmail, $userName);
        $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] == UPLOAD_ERR_OK) {
          $tmpName = $_FILES['avatar']['tmp_name'];
          $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
          if (in_array($ext, $allowedExt) && @getimagesize($tmpName) !== false) {
            $avatarName = 'avatar_' . md5($userEmail) . '_' . time() . '.' . $ext;
            if (move_uploaded_file($tmpName, $avatarDir . $avatarName)) {
              $profile['avatar'] = 'uploads/avatars/' . $avatarName;
            }
          } else {
            $error = 'Profile picture must be a valid JPG, PNG, WEBP, or GIF image.';
          }
        }

        if ($error == '') {
          $profile['username'] = $newUsername;
          $profile['course'] = $newCourse;
          $profile['facebook'] = $newFacebook;
          $profile['discord'] = $newDiscord;
          $profile['instagram'] = $newInstagram;
          $profile['other_platform'] = $newOtherPlatform;
          $profile['other_handle'] = $newOtherHandle;
          $users[$userEmail] = $profile;
          writeJsonData($usersFile, $users);

          foreach ($listings as $idx => $item) {
            if (strtolower($item['owner_email'] ?? '') == $userEmail) {
              $listings[$idx]['posted_by'] = $newUsername;
            }
          }
          writeJsonData($dataFile, $listings);

          $userName = $newUsername;
          $_SESSION['user_name'] = $newUsername;
          $currentUser = $profile;
          $notice = 'Account settings saved and synced across your posts.';
        }
      }
      $page = 'settings';
    }

    // Save a report against a post or account
    if ($action == 'submit_report') {
      $targetType = $_POST['target_type'] ?? 'post';
      $targetId = $_POST['target_id'] ?? '';
      $targetLabel = trim($_POST['target_label'] ?? '');
      $reason = trim($_POST['reason'] ?? 'Troll / Spam');
      $details = trim($_POST['details'] ?? '');

      array_unshift($reports, [
        'id' => uniqid('rep_'),
        'target_type' => $targetType,
        'target_id' => $targetId,
        'target_label' => $targetLabel,
        'reason' => $reason,
        'details' => $details,
        'reported_by' => $userEmail,
        'status' => 'Open',
        'date' => date('Y-m-d H:i')
      ]);
      writeJsonData($reportsFile, $reports);
      $notice = 'Report sent to support.';
      $page = ($targetType == 'account') ? 'profile' : 'details';
    }

    // Save messages sent through the Contact Support modal
    if ($action == 'contact_mods' || $action == 'contact_support') {
      $subject = trim($_POST['subject'] ?? '');
      $message = trim($_POST['message'] ?? '');
      $returnPage = $_POST['return_page'] ?? 'marketplace';
      if (!in_array($returnPage, $allowedPages)) {
        $returnPage = 'marketplace';
      }
      if ($message == '') {
        $error = 'Please enter a message for support.';
      } else {
        array_unshift($supportMsgs, [
          'id' => uniqid('msg_'),
          'from_name' => $userName,
          'from_email' => $userEmail,
          'subject' => ($subject != '') ? $subject : 'Support Inquiry',
          'message' => $message,
          'date' => date('Y-m-d H:i')
        ]);
        writeJsonData($supportFile, $supportMsgs);
        $notice = 'Message sent to support!';
      }
      $page = $returnPage;
    }

    // Admin moderation actions (only runs if $isAdmin is true)
    if ($isAdmin && $action == 'admin_action') {
      $adminCmd = $_POST['admin_cmd'] ?? '';
      $returnToPage = $_POST['return_page'] ?? 'admin';
      if (!in_array($returnToPage, $allowedPages)) {
        $returnToPage = 'admin';
      }

      if ($adminCmd == 'dismiss_report') {
        $repId = $_POST['report_id'] ?? '';
        foreach ($reports as $idx => $r) {
          if ($r['id'] == $repId) {
            $reports[$idx]['status'] = 'Resolved';
          }
        }
        writeJsonData($reportsFile, $reports);
        $notice = 'Report marked as resolved.';
        $page = $returnToPage;
      } elseif ($adminCmd == 'reopen_report') {
        $repId = $_POST['report_id'] ?? '';
        foreach ($reports as $idx => $r) {
          if ($r['id'] == $repId) {
            $reports[$idx]['status'] = 'Open';
          }
        }
        writeJsonData($reportsFile, $reports);
        $notice = 'Report reopened.';
        $page = $returnToPage;
      } elseif ($adminCmd == 'remove_post') {
        $postId = $_POST['post_id'] ?? '';
        $reasonInput = trim($_POST['moderation_reason'] ?? '');
        if ($reasonInput === '') {
          $error = 'Please enter a required reason note before removing a post.';
        } else {
          $updatedAny = false;
          foreach ($listings as $idx => $item) {
            if ($item['id'] == $postId) {
              $listings[$idx]['hidden_by_admin'] = true;
              $listings[$idx]['moderation_reason'] = $reasonInput;
              $listings[$idx]['moderated_at'] = time();
              $updatedAny = true;
              break;
            }
          }
          if ($updatedAny) {
            writeJsonData($dataFile, $listings);
            $notice = 'Post removed from feed and flagged in the owner\'s Locker with your reason note.';
          } else {
            $error = 'Listing could not be found.';
          }
        }
        $page = $returnToPage;
      } elseif ($adminCmd == 'restore_post') {
        $postId = $_POST['post_id'] ?? '';
        $restoredAny = false;
        foreach ($listings as $idx => $item) {
          if ($item['id'] == $postId) {
            $listings[$idx]['hidden_by_admin'] = false;
            $listings[$idx]['moderation_reason'] = '';
            $listings[$idx]['moderated_at'] = null;
            $restoredAny = true;
            break;
          }
        }
        if ($restoredAny) {
          writeJsonData($dataFile, $listings);
          $notice = 'Post restored to the Marketplace feed.';
        }
        $page = $returnToPage;
      } elseif ($adminCmd == 'purge_post') {
        $postId = $_POST['post_id'] ?? '';
        foreach ($listings as $item) {
          if ($item['id'] == $postId && isset($item['buyer_rating']) && is_numeric($item['buyer_rating']) && (int)$item['buyer_rating'] >= 1) {
            recordSellerRating($usersFile, $item['owner_email'] ?? '', $item['id'], (int)$item['buyer_rating']);
          }
          if ($item['id'] == $postId) {
            $imgs = getItemImages($item);
            foreach ($imgs as $imgPath) {
              $fullPath = __DIR__ . '/' . $imgPath;
              if (basename($imgPath) != 'sample.png' && file_exists($fullPath)) {
                unlink($fullPath);
              }
            }
          }
        }
        $listings = array_values(array_filter($listings, function ($item) use ($postId) {
          return $item['id'] != $postId;
        }));
        $users = readJsonData($usersFile);
        $currentUser = getProfileData($users, $userEmail, $userName);
        writeJsonData($dataFile, $listings);
        $notice = 'Listing permanently deleted.';
        $page = $returnToPage;
      } elseif ($adminCmd == 'toggle_suspend') {
        $targetAcc = strtolower(trim($_POST['target_email'] ?? ''));
        if ($targetAcc != '') {
          $uData = getProfileData($users, $targetAcc, $targetAcc);
          $uData['suspended'] = !$uData['suspended'];
          $users[$targetAcc] = $uData;
          writeJsonData($usersFile, $users);
          $notice = $uData['suspended'] ? 'Account suspended.' : 'Account suspension lifted.';
        }
        $page = $returnToPage;
      }
    }
  }
}

$needsGuidelinesModal = empty($currentUser['guidelines_accepted']);

// Group open post reports by post ID so authors can see active review notices in My Locker
$openReportsByPost = [];
foreach ($reports as $rep) {
  if (($rep['target_type'] ?? '') === 'post' && ($rep['status'] ?? 'Open') === 'Open') {
    $rPostId = trim((string)($rep['target_id'] ?? ''));
    if ($rPostId !== '') {
      $openReportsByPost[$rPostId][] = $rep;
    }
  }
}

// Gather locker counts, claimed items, and available programs for the filter dropdown
$myItems = [];
$claimedByMe = [];
$pendingReviewCount = 0;
$availableCourses = [];
foreach ($listings as $item) {
  $isHiddenByAdmin = !empty($item['hidden_by_admin']);

  if (!$isHiddenByAdmin) {
    $ownerProf = getProfileData($users, $item['owner_email'] ?? '', $item['posted_by'] ?? 'PUP Student');
    $generalProgram = normalizeProgramName($ownerProf['course'] ?? '');
    if ($generalProgram != '' && !in_array($generalProgram, $availableCourses)) {
      $availableCourses[] = $generalProgram;
    }
  }

  if (isset($item['owner_email']) && strtolower($item['owner_email']) == $userEmail) {
    $myItems[] = $item;
  }

  if (!$isHiddenByAdmin && isset($item['claimed_by']) && strtolower($item['claimed_by']) == $userEmail && empty($item['hidden_from_buyer_history'])) {
    $claimedByMe[] = $item;
    $hasRating = isset($item['buyer_rating']) && is_numeric($item['buyer_rating']) && (int)$item['buyer_rating'] >= 1;
    if (!empty($item['transaction_done']) && !$hasRating) {
      $pendingReviewCount++;
    }
  }
}
sort($availableCourses);
$myLockerCount = count($myItems) + $pendingReviewCount;

// Read marketplace filters and sorting options from GET params
$isFilterSubmit = isset($_GET['filter_applied']) && $_GET['filter_applied'] == '1';
$search = isset($_GET['q']) ? strtolower(trim($_GET['q'])) : '';
$selectedTypes = (isset($_GET['types']) && is_array($_GET['types'])) ? $_GET['types'] : [];
$selectedTagsFilter = (isset($_GET['tags']) && is_array($_GET['tags'])) ? $_GET['tags'] : [];
$selectedMeetup = isset($_GET['meetup_spot']) ? trim($_GET['meetup_spot']) : '';
$selectedCourse = isset($_GET['course_filter']) ? normalizeProgramName($_GET['course_filter']) : '';
$availableOnly = $isFilterSubmit
  ? (isset($_GET['available_only']) && $_GET['available_only'] == '1')
  : true;
$pricedOnly = (isset($_GET['priced_only']) && $_GET['priced_only'] == '1');
$sortBy = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'newest';

if ($pricedOnly && !in_array('Budget Sell', $selectedTypes)) {
  $selectedTypes[] = 'Budget Sell';
}
$priceSortActive = $pricedOnly || ($selectedTypes === ['Budget Sell']);

// Counts for the small badges on each filter accordion header
$typeActiveCount = count($selectedTypes);
$campusActiveCount = ($selectedMeetup != '' ? 1 : 0) + ($selectedCourse != '' ? 1 : 0);
$sortPriceActiveCount = ($pricedOnly ? 1 : 0) + ($sortBy != 'newest' ? 1 : 0);
$tagsActiveCount = count($selectedTagsFilter);

// Filter out admin-hidden posts and suspended sellers, then apply search/filter criteria
$visibleListings = [];
foreach ($listings as $pos => $item) {
  if (!empty($item['hidden_by_admin'])) {
    continue;
  }

  $ownerProf = getProfileData($users, $item['owner_email'] ?? '', $item['posted_by'] ?? 'PUP Student');
  if ($ownerProf['suspended']) {
    continue;
  }

  $item['_fallback_order'] = $pos;

  $matchesSearch = true;
  if ($search != '') {
    $spotText = strtolower($item['meetup_spot'] ?? '');
    $inTitle = strpos(strtolower($item['title']), $search) !== false;
    $inDesc = strpos(strtolower($item['description']), $search) !== false;
    $inSpot = strpos($spotText, $search) !== false;
    if (!$inTitle && !$inDesc && !$inSpot) {
      $matchesSearch = false;
    }
  }

  $matchesType = true;
  if (count($selectedTypes) > 0) {
    if (!in_array($item['type'], $selectedTypes)) {
      $matchesType = false;
    }
  }

  if ($pricedOnly && $item['type'] != 'Budget Sell') {
    $matchesType = false;
  }

  $matchesMeetup = true;
  if ($selectedMeetup != '') {
    $itemSpot = $item['meetup_spot'] ?? 'PUP Main Building';
    if ($itemSpot != $selectedMeetup) {
      $matchesMeetup = false;
    }
  }

  $matchesCourse = true;
  if ($selectedCourse != '') {
    $ownerProgram = normalizeProgramName($ownerProf['course'] ?? '');
    if (strcasecmp($ownerProgram, $selectedCourse) != 0) {
      $matchesCourse = false;
    }
  }

  $matchesTag = true;
  if (count($selectedTagsFilter) > 0) {
    $hasAnySelectedTag = false;
    foreach ($selectedTagsFilter as $checkedTag) {
      if (in_array($checkedTag, $item['tags'])) {
        $hasAnySelectedTag = true;
        break;
      }
    }
    if (!$hasAnySelectedTag) {
      $matchesTag = false;
    }
  }

  $matchesStatus = true;
  if ($availableOnly && $item['status'] != 'Available') {
    $matchesStatus = false;
  }

  if ($matchesSearch && $matchesType && $matchesMeetup && $matchesCourse && $matchesTag && $matchesStatus) {
    $visibleListings[] = $item;
  }
}

// Sort visible listings by price (when allowed) or post date
usort($visibleListings, function ($a, $b) use ($sortBy, $priceSortActive) {
  if ($priceSortActive && in_array($sortBy, ['price_low', 'price_high'])) {
    $pa = parseOfferPrice($a['offer'] ?? '');
    $pb = parseOfferPrice($b['offer'] ?? '');
    if ($pa != $pb) {
      return ($sortBy == 'price_low') ? (($pa < $pb) ? -1 : 1) : (($pa > $pb) ? -1 : 1);
    }
  }

  $ta = !empty($a['created_at']) ? (int)$a['created_at'] : -($a['_fallback_order'] ?? 0);
  $tb = !empty($b['created_at']) ? (int)$b['created_at'] : -($b['_fallback_order'] ?? 0);
  if ($ta == $tb) {
    return ($a['_fallback_order'] ?? 0) <=> ($b['_fallback_order'] ?? 0);
  }
  if ($sortBy == 'oldest') {
    return ($ta < $tb) ? -1 : 1;
  }
  return ($ta > $tb) ? -1 : 1;
});

// Look up the target listing for the details page (only owner or admin can view a hidden post)
$selectedItem = null;
if ($page == 'details' && isset($_GET['id'])) {
  foreach ($listings as $item) {
    if ($item['id'] == $_GET['id']) {
      $canViewHidden = $isAdmin || (strtolower($item['owner_email'] ?? '') == $userEmail);
      if (empty($item['hidden_by_admin']) || $canViewHidden) {
        $selectedItem = $item;
      }
      break;
    }
  }
}

// Look up the user's own listing for the edit page and verify it is not locked or hidden
$editingItem = null;
if ($page == 'edit' && isset($_GET['id'])) {
  foreach ($listings as $item) {
    if ($item['id'] == $_GET['id'] && strtolower($item['owner_email'] ?? '') == $userEmail) {
      if (!empty($item['hidden_by_admin'])) {
        $error = 'This listing was removed by an admin and cannot be edited while hidden.';
        $page = 'locker';
      } elseif (isPostLockedFromEdit($item)) {
        $error = 'This listing has already completed its transaction or review and can no longer be edited.';
        $page = 'locker';
      } else {
        $editingItem = $item;
      }
      break;
    }
  }
  if ($page == 'edit' && $editingItem == null) {
    $error = 'Listing not found or you do not have permission to edit it.';
    $page = 'locker';
  }
}

// Inline SVG placeholder when a listing has no photos attached
$fallbackImage = 'data:image/svg+xml;utf8,' . rawurlencode(
  '<svg xmlns="http://www.w3.org/2000/svg" width="600" height="360" viewBox="0 0 600 360">' .
  '<rect width="600" height="360" fill="#f5eded"/>' .
  '<rect x="24" y="24" width="552" height="312" rx="16" fill="none" stroke="#c89d9d" stroke-width="2" stroke-dasharray="8 8"/>' .
  '<text x="300" y="175" font-family="Arial, sans-serif" font-size="22" font-weight="bold" fill="#7a1c1c" text-anchor="middle">ScrapHub Material</text>' .
  '<text x="300" y="205" font-family="Arial, sans-serif" font-size="14" fill="#6e4b4b" text-anchor="middle">PUP Sta. Mesa Student Exchange</text>' .
  '</svg>'
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>ScrapHub - Campus Circular Marketplace</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <div class="brand-row">
        <div class="brand-left">
          <img src="uploads/logo.png" alt="ScrapHub Logo" class="brand-logo-sm">
          <div>
            <div class="title-line">
              <h1>ScrapHub</h1>
              <span class="campus-pill">PUP STA. MESA</span>
            </div>
            <p class="subtitle">Campus Circular Marketplace &amp; Upcycle Network</p>
          </div>
        </div>

        <div class="user-box">
          <?php if ($currentUser['avatar'] != '' && file_exists(__DIR__ . '/' . $currentUser['avatar'])): ?>
            <img src="<?php echo htmlspecialchars($currentUser['avatar']); ?>" alt="Avatar" class="nav-avatar">
          <?php else: ?>
            <div class="nav-avatar-fallback"><?php echo strtoupper(substr($userName, 0, 1)); ?></div>
          <?php endif; ?>
          <div class="user-text">
            <strong><?php echo htmlspecialchars($userName); ?></strong>
            <span><?php echo htmlspecialchars($userEmail); ?></span>
          </div>
          <a href="index.php?page=settings" class="btn-icon-white" title="Account Settings" aria-label="Account Settings">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <circle cx="12" cy="12" r="3"></circle>
              <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l-.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
            </svg>
          </a>
          <a href="index.php?action=logout" class="btn-icon-white" title="Sign Out" aria-label="Sign Out">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
              <polyline points="16 17 21 12 16 7"></polyline>
              <line x1="21" y1="12" x2="9" y2="12"></line>
            </svg>
          </a>
        </div>
      </div>

      <nav class="nav-bar nav-bar-split" aria-label="Main Navigation">
        <div class="nav-links-group">
          <a href="index.php?page=marketplace" class="nav-tab <?php if ($page == 'marketplace' || $page == 'details') echo 'is-active'; ?>">
            Marketplace
          </a>
          <a href="index.php?page=post" class="nav-tab <?php if ($page == 'post' || $page == 'edit') echo 'is-active'; ?>">
            + Post a Scrap
          </a>
          <a href="index.php?page=locker" class="nav-tab <?php if ($page == 'locker') echo 'is-active'; ?>">
            My Locker
            <span class="locker-count"><?php echo $myLockerCount; ?></span>
          </a>
          <a href="index.php?page=profile&user=<?php echo urlencode($userEmail); ?>" class="nav-tab <?php if ($page == 'profile') echo 'is-active'; ?>">
            My Profile
          </a>
          <a href="index.php?page=settings" class="nav-tab <?php if ($page == 'settings') echo 'is-active'; ?>">
            Settings
          </a>
          <?php if ($isAdmin): ?>
            <a href="index.php?page=admin" class="nav-tab <?php if ($page == 'admin') echo 'is-active'; ?>">
              Admin
            </a>
          <?php endif; ?>
        </div>

        <div class="nav-right-group">
          <?php if ($isAdminAccount): ?>
            <?php if ($isAdmin): ?>
              <a href="index.php?page=<?php echo htmlspecialchars($page); ?>&amp;switch_mode=student" class="nav-tab nav-support-btn" title="Switch to regular student view">
                Student View
              </a>
            <?php else: ?>
              <a href="index.php?page=admin&amp;switch_mode=admin" class="nav-tab nav-support-btn" title="Switch to admin moderation view">
                Admin View
              </a>
            <?php endif; ?>
          <?php endif; ?>
          <button type="button" id="openGuidelinesModalBtn" class="nav-tab nav-support-btn">
            Guidelines
          </button>
          <button type="button" id="openSupportModalBtn" class="nav-tab nav-support-btn">
            Contact Support
          </button>
        </div>
      </nav>
    </div>
  </header>

  <main class="main-wrap">
    <?php if ($error != ''): ?>
      <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($page == 'marketplace'): ?>
      <div class="marketplace-layout">
        <aside class="panel filter-sidebar">
          <div class="sidebar-head">
            <span class="badge-maroon">Refine Feed</span>
            <h3>Filter Scraps</h3>
          </div>

          <form method="GET" action="index.php" class="sidebar-form">
            <input type="hidden" name="page" value="marketplace">
            <input type="hidden" name="filter_applied" value="1">

            <div class="sidebar-top-box">
              <label class="sr-only" for="searchInput">Keyword Search</label>
              <input
                type="text"
                id="searchInput"
                name="q"
                value="<?php echo htmlspecialchars($search); ?>"
                placeholder="Search materials, spot, or notes..."
              >

              <label class="check-row" style="margin-top: 10px;">
                <input
                  type="checkbox"
                  name="available_only"
                  value="1"
                  <?php if ($availableOnly) echo 'checked'; ?>
                >
                <span>Available items only</span>
              </label>
            </div>

            <details class="filter-accordion" open>
              <summary class="filter-summary">
                <span>Listing Type</span>
                <?php if ($typeActiveCount > 0): ?>
                  <span class="filter-pill-count"><?php echo $typeActiveCount; ?></span>
                <?php endif; ?>
              </summary>
              <div class="filter-accordion-body">
                <div class="check-stack">
                  <?php foreach ($listingTypes as $lType): ?>
                    <label class="check-row">
                      <input
                        type="checkbox"
                        name="types[]"
                        value="<?php echo htmlspecialchars($lType); ?>"
                        class="type-checkbox"
                        <?php if (in_array($lType, $selectedTypes)) echo 'checked'; ?>
                      >
                      <span><?php echo htmlspecialchars($lType); ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            </details>

            <details class="filter-accordion" <?php if ($campusActiveCount > 0) echo 'open'; ?>>
              <summary class="filter-summary">
                <span>Campus &amp; Program</span>
                <?php if ($campusActiveCount > 0): ?>
                  <span class="filter-pill-count"><?php echo $campusActiveCount; ?></span>
                <?php endif; ?>
              </summary>
              <div class="filter-accordion-body">
                <div class="accordion-field">
                  <label class="mini-label" for="meetupFilterSelect">Meetup Spot</label>
                  <select id="meetupFilterSelect" name="meetup_spot">
                    <option value="">All Meetup Spots</option>
                    <?php foreach ($meetupSpots as $spot): ?>
                      <option value="<?php echo htmlspecialchars($spot); ?>" <?php if ($selectedMeetup == $spot) echo 'selected'; ?>>
                        <?php echo htmlspecialchars($spot); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="accordion-field">
                  <label class="mini-label" for="courseFilterSelect">Program</label>
                  <select id="courseFilterSelect" name="course_filter">
                    <option value="">All Programs</option>
                    <?php foreach ($availableCourses as $courseOpt): ?>
                      <option value="<?php echo htmlspecialchars($courseOpt); ?>" <?php if (strcasecmp($selectedCourse, $courseOpt) == 0) echo 'selected'; ?>>
                        <?php echo htmlspecialchars($courseOpt); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            </details>

            <details class="filter-accordion" <?php if ($sortPriceActiveCount > 0) echo 'open'; ?>>
              <summary class="filter-summary">
                <span>Sort &amp; Price</span>
                <?php if ($sortPriceActiveCount > 0): ?>
                  <span class="filter-pill-count"><?php echo $sortPriceActiveCount; ?></span>
                <?php endif; ?>
              </summary>
              <div class="filter-accordion-body">
                <label class="check-row" style="margin-bottom: 10px;">
                  <input
                    type="checkbox"
                    id="pricedOnlyCheck"
                    name="priced_only"
                    value="1"
                    <?php if ($pricedOnly) echo 'checked'; ?>
                  >
                  <span>Priced items only (Budget Sell)</span>
                </label>

                <label class="mini-label" for="sortBySelect">Order Results</label>
                <select id="sortBySelect" name="sort_by">
                  <option value="newest" <?php if ($sortBy == 'newest') echo 'selected'; ?>>Newest First</option>
                  <option value="oldest" <?php if ($sortBy == 'oldest') echo 'selected'; ?>>Oldest First</option>
                  <option value="price_low" <?php if ($sortBy == 'price_low') echo 'selected'; ?> <?php if (!$priceSortActive) echo 'disabled'; ?>>Price: Low to High</option>
                  <option value="price_high" <?php if ($sortBy == 'price_high') echo 'selected'; ?> <?php if (!$priceSortActive) echo 'disabled'; ?>>Price: High to Low</option>
                </select>
              </div>
            </details>

            <details class="filter-accordion" <?php if ($tagsActiveCount > 0) echo 'open'; ?>>
              <summary class="filter-summary">
                <span>Preset Tags</span>
                <?php if ($tagsActiveCount > 0): ?>
                  <span class="filter-pill-count"><?php echo $tagsActiveCount; ?></span>
                <?php endif; ?>
              </summary>
              <div class="filter-accordion-body">
                <div class="check-stack">
                  <?php foreach ($presetTags as $tag): ?>
                    <label class="check-row">
                      <input
                        type="checkbox"
                        name="tags[]"
                        value="<?php echo htmlspecialchars($tag); ?>"
                        <?php if (in_array($tag, $selectedTagsFilter)) echo 'checked'; ?>
                      >
                      <span><?php echo htmlspecialchars($tag); ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            </details>

            <div class="sidebar-actions-row">
              <button type="submit" class="btn-maroon">Apply Filters</button>
              <a href="index.php?page=marketplace" class="btn-light">Reset</a>
            </div>
          </form>
        </aside>

        <section class="panel marketplace-main">
          <div class="section-head">
            <div>
              <span class="badge-maroon">Browse Supplies</span>
              <h2>Marketplace Feed</h2>
            </div>
            <span class="count-tag"><?php echo count($visibleListings); ?> listings</span>
          </div>

          <?php if (count($visibleListings) == 0): ?>
            <div class="empty-box">
              <p>No listings match your selected filters right now.</p>
              <a href="index.php?page=marketplace" class="btn-light">Clear Filters</a>
            </div>
          <?php else: ?>
            <div class="cards-grid">
              <?php foreach ($visibleListings as $item): ?>
                <?php
                  $itemImages = getItemImages($item);
                  $coverImg = (count($itemImages) > 0) ? $itemImages[0] : $fallbackImage;
                  $photoCount = count($itemImages);
                  $isClaimed = ($item['status'] != 'Available');
                  $detailUrl = 'index.php?page=details&id=' . urlencode($item['id']);
                  $sellerProf = getProfileData($users, $item['owner_email'] ?? '', $item['posted_by'] ?? 'PUP Student');
                  $sellerProgram = normalizeProgramName($sellerProf['course'] ?? '');
                  $sellerRating = getSellerRatingSummary($users, $listings, $sellerProf['email']);
                  $itemSpot = !empty($item['meetup_spot']) ? $item['meetup_spot'] : 'PUP Main Building';
                  $postedLabel = formatPostTime($item['created_at'] ?? '');
                ?>
                <article class="scrap-card <?php if ($isClaimed) echo 'is-claimed'; ?>">
                  <a href="<?php echo $detailUrl; ?>" class="card-img-link">
                    <div class="card-img-wrap">
                      <img src="<?php echo htmlspecialchars($coverImg); ?>" alt="<?php echo htmlspecialchars($item['title']); ?>">
                      <span class="status-chip <?php echo $isClaimed ? 'chip-sold' : 'chip-avail'; ?>">
                        <?php echo htmlspecialchars($item['status']); ?>
                      </span>
                      <?php if ($photoCount > 1): ?>
                        <span class="photo-count-chip">+<?php echo $photoCount - 1; ?> more photos</span>
                      <?php endif; ?>
                    </div>
                  </a>

                  <div class="card-body">
                    <div class="card-top-meta">
                      <span class="type-label"><?php echo htmlspecialchars($item['type']); ?></span>
                      <span class="card-time"><?php echo htmlspecialchars($postedLabel); ?></span>
                    </div>
                    <h3>
                      <a href="<?php echo $detailUrl; ?>" class="card-title-link">
                        <?php echo htmlspecialchars($item['title']); ?>
                      </a>
                    </h3>
                    <p class="card-desc"><?php echo htmlspecialchars($item['description']); ?></p>

                    <div class="card-meta">
                      <p><strong>Offer:</strong> <?php echo htmlspecialchars($item['offer']); ?></p>
                      <p><strong>Meetup:</strong> <?php echo htmlspecialchars($itemSpot); ?></p>
                      <p>
                        <strong>Posted by:</strong>
                        <a href="index.php?page=profile&user=<?php echo urlencode($sellerProf['email']); ?>" class="inline-seller-link">
                          <?php echo htmlspecialchars($sellerProf['username']); ?>
                        </a>
                        <?php if ($sellerProgram != ''): ?>
                          <span class="seller-course-tag">(<?php echo htmlspecialchars($sellerProgram); ?>)</span>
                        <?php endif; ?>
                      </p>
                      <p><?php echo renderStarsHtml($sellerRating['avg'], $sellerRating['count']); ?></p>
                    </div>

                    <div class="tag-row">
                      <?php foreach ($item['tags'] as $tag): ?>
                        <span class="tag-pill"><?php echo htmlspecialchars($tag); ?></span>
                      <?php endforeach; ?>
                    </div>

                    <div class="card-buttons">
                      <a href="<?php echo $detailUrl; ?>" class="btn-maroon btn-full">View Details &amp; Photos</a>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      </div>

    <?php elseif ($page == 'details'): ?>
      <?php
        $isOwnPost = ($selectedItem != null && strtolower($selectedItem['owner_email'] ?? '') == $userEmail);
      ?>
      <section class="panel">
        <div class="details-topbar" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
          <a href="index.php?page=marketplace" class="btn-light">&larr; Back to Marketplace</a>
          <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <?php if ($selectedItem != null && $isAdmin && empty($selectedItem['hidden_by_admin'])): ?>
              <button
                type="button"
                class="btn-danger open-admin-remove-modal-btn"
                data-post-id="<?php echo htmlspecialchars($selectedItem['id']); ?>"
                data-post-title="<?php echo htmlspecialchars($selectedItem['title']); ?>"
                data-return-page="details"
              >
                Remove Post
              </button>
            <?php endif; ?>
            <?php if ($selectedItem != null && !$isOwnPost && empty($selectedItem['hidden_by_admin'])): ?>
              <button type="button" class="btn-outline-maroon" onclick="document.getElementById('reportPostBox').classList.toggle('is-hidden')">
                Report Listing
              </button>
            <?php endif; ?>
          </div>
        </div>

        <?php if ($selectedItem == null): ?>
          <div class="empty-box">
            <p>Sorry, that listing could not be found or has been removed.</p>
            <a href="index.php?page=marketplace" class="btn-maroon">Return to Marketplace</a>
          </div>
        <?php else: ?>
          <?php
            $gallery = getItemImages($selectedItem);
            if (count($gallery) == 0) {
              $gallery[] = $fallbackImage;
            }
            $isHiddenByAdmin = !empty($selectedItem['hidden_by_admin']);
            $modReason = trim((string)($selectedItem['moderation_reason'] ?? 'Off-topic / Not a scrap material'));
            $isClaimed = ($selectedItem['status'] != 'Available');
            $isLocked = isPostLockedFromEdit($selectedItem);
            $sellerProf = getProfileData($users, $selectedItem['owner_email'] ?? '', $selectedItem['posted_by'] ?? 'PUP Student');
            $sellerProgram = normalizeProgramName($sellerProf['course'] ?? '');
            $sellerRating = getSellerRatingSummary($users, $listings, $sellerProf['email']);
            $itemSpot = !empty($selectedItem['meetup_spot']) ? $selectedItem['meetup_spot'] : 'PUP Main Building';
            $postedLabel = formatPostTime($selectedItem['created_at'] ?? '');
          ?>

          <?php if ($isHiddenByAdmin): ?>
            <div class="alert-error" style="margin-top: 14px;">
              <strong>Removed by Admin:</strong> <?php echo htmlspecialchars($modReason); ?>. This listing is hidden from the public Marketplace feed.
            </div>
          <?php endif; ?>

          <?php if (!$isOwnPost && !$isHiddenByAdmin): ?>
            <div id="reportPostBox" class="report-panel is-hidden">
              <h4>Report This Listing to Support</h4>
              <form method="POST" action="index.php?page=details&id=<?php echo urlencode($selectedItem['id']); ?>">
                <input type="hidden" name="action" value="submit_report">
                <input type="hidden" name="target_type" value="post">
                <input type="hidden" name="target_id" value="<?php echo htmlspecialchars($selectedItem['id']); ?>">
                <input type="hidden" name="target_label" value="<?php echo htmlspecialchars($selectedItem['title'] . ' (' . $sellerProf['email'] . ')'); ?>">

                <div class="form-two-col">
                  <label>
                    Reason
                    <select name="reason">
                      <option value="Troll / Spam">Troll / Spam</option>
                      <option value="Scam / Misleading">Scam / Misleading</option>
                      <option value="Inappropriate Listing">Inappropriate Listing</option>
                    </select>
                  </label>
                  <label>
                    Details
                    <input type="text" name="details" placeholder="Briefly describe the issue...">
                  </label>
                </div>
                <button type="submit" class="btn-danger">Submit Report</button>
              </form>
            </div>
          <?php endif; ?>

          <div class="details-grid">
            <div class="gallery-col">
              <div class="main-photo-box">
                <img id="detailMainImg" src="<?php echo htmlspecialchars($gallery[0]); ?>" alt="<?php echo htmlspecialchars($selectedItem['title']); ?>">
              </div>

              <?php if (count($gallery) > 1): ?>
                <div class="thumb-strip">
                  <?php foreach ($gallery as $idx => $imgSrc): ?>
                    <button type="button" class="thumb-btn <?php if ($idx == 0) echo 'is-selected'; ?>" data-src="<?php echo htmlspecialchars($imgSrc); ?>">
                      <img src="<?php echo htmlspecialchars($imgSrc); ?>" alt="Photo <?php echo $idx + 1; ?>">
                    </button>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <div class="info-col">
              <div class="detail-badges">
                <span class="type-label"><?php echo htmlspecialchars($selectedItem['type']); ?></span>
                <?php if ($isHiddenByAdmin): ?>
                  <span class="status-chip chip-sold">Removed by Admin</span>
                <?php else: ?>
                  <span class="detail-status <?php echo $isClaimed ? 'chip-sold' : 'chip-avail'; ?>">
                    <?php echo htmlspecialchars($selectedItem['status']); ?>
                  </span>
                <?php endif; ?>
                <span class="card-time"><?php echo htmlspecialchars($postedLabel); ?></span>
              </div>

              <h2 class="detail-title"><?php echo htmlspecialchars($selectedItem['title']); ?></h2>
              <p class="detail-offer"><?php echo htmlspecialchars($selectedItem['offer']); ?></p>

              <div class="detail-section">
                <h3>Campus Meetup Spot</h3>
                <p><strong><?php echo htmlspecialchars($itemSpot); ?></strong></p>
              </div>

              <div class="detail-section">
                <h3>Description &amp; Condition</h3>
                <p><?php echo nl2br(htmlspecialchars($selectedItem['description'])); ?></p>
              </div>

              <div class="detail-section">
                <h3>Seller &amp; Meetup Info</h3>
                <div class="seller-card-box">
                  <div class="seller-card-header">
                    <div class="seller-card-id">
                      <?php if ($sellerProf['avatar'] != '' && file_exists(__DIR__ . '/' . $sellerProf['avatar'])): ?>
                        <img src="<?php echo htmlspecialchars($sellerProf['avatar']); ?>" alt="Seller" class="seller-avatar-sm">
                      <?php else: ?>
                        <div class="seller-avatar-fallback"><?php echo strtoupper(substr($sellerProf['username'], 0, 1)); ?></div>
                      <?php endif; ?>
                      <div>
                        <strong><?php echo htmlspecialchars($sellerProf['username']); ?></strong>
                        <span class="seller-sub">
                          <?php echo $sellerProgram != '' ? htmlspecialchars($sellerProgram) : 'PUP Sta. Mesa Student'; ?>
                        </span>
                        <div><?php echo renderStarsHtml($sellerRating['avg'], $sellerRating['count']); ?></div>
                      </div>
                    </div>

                    <a href="index.php?page=profile&user=<?php echo urlencode($sellerProf['email']); ?>" class="btn-outline-maroon">
                      View Seller Profile
                    </a>
                  </div>

                  <div class="card-meta" style="margin-bottom: 0;">
                    <p><strong>PUP Webmail:</strong> <?php echo htmlspecialchars($sellerProf['email']); ?></p>
                    <?php if ($sellerProf['facebook'] != ''): ?>
                      <p><strong>Facebook:</strong> <?php echo htmlspecialchars($sellerProf['facebook']); ?></p>
                    <?php endif; ?>
                    <?php if ($sellerProf['discord'] != ''): ?>
                      <p><strong>Discord:</strong> <?php echo htmlspecialchars($sellerProf['discord']); ?></p>
                    <?php endif; ?>
                    <?php if ($sellerProf['instagram'] != ''): ?>
                      <p><strong>Instagram:</strong> <?php echo htmlspecialchars($sellerProf['instagram']); ?></p>
                    <?php endif; ?>
                    <?php if ($sellerProf['other_platform'] != '' || $sellerProf['other_handle'] != ''): ?>
                      <p>
                        <strong><?php echo htmlspecialchars($sellerProf['other_platform'] != '' ? $sellerProf['other_platform'] : 'Other Contact'); ?>:</strong>
                        <?php echo htmlspecialchars($sellerProf['other_handle']); ?>
                      </p>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <div class="detail-section">
                <h3>Tags</h3>
                <div class="tag-row">
                  <?php foreach ($selectedItem['tags'] as $tag): ?>
                    <span class="tag-pill"><?php echo htmlspecialchars($tag); ?></span>
                  <?php endforeach; ?>
                </div>
              </div>

              <?php if ($isOwnPost): ?>
                <div class="form-actions">
                  <?php if (!$isLocked && !$isHiddenByAdmin): ?>
                    <a href="index.php?page=edit&id=<?php echo urlencode($selectedItem['id']); ?>" class="btn-maroon" style="flex: 1;">Edit</a>
                  <?php endif; ?>
                  <form method="POST" action="index.php?page=locker" style="flex: 1;" data-confirm-title="Remove Listing" data-confirm-message="Are you sure you want to remove this post from ScrapHub?" data-confirm-btn="Remove">
                    <input type="hidden" name="action" value="delete_item">
                    <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($selectedItem['id']); ?>">
                    <button type="submit" class="btn-danger btn-full">Remove</button>
                  </form>
                </div>
              <?php elseif (!$isHiddenByAdmin && !$isClaimed): ?>
                <form method="POST" action="index.php?page=details&id=<?php echo urlencode($selectedItem['id']); ?>" data-confirm-title="Claim Item" data-confirm-message="Are you sure you want to claim this item?" data-confirm-btn="Claim">
                  <input type="hidden" name="action" value="claim_item">
                  <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($selectedItem['id']); ?>">
                  <input type="hidden" name="return_to" value="details">
                  <button type="submit" class="btn-maroon btn-full">Claim</button>
                </form>
              <?php elseif (!$isHiddenByAdmin): ?>
                <div class="sold-banner">
                  <?php echo $isLocked ? 'This transaction is completed.' : 'This item has already been claimed.'; ?>
                </div>
                <?php if (strtolower($selectedItem['claimed_by'] ?? '') == $userEmail && empty($selectedItem['transaction_done'])): ?>
                  <form method="POST" action="index.php?page=details&id=<?php echo urlencode($selectedItem['id']); ?>" style="margin-top: 10px;" data-confirm-title="Release Claim" data-confirm-message="Are you sure you want to release your claim and make this item Available again?" data-confirm-btn="Release Claim">
                    <input type="hidden" name="action" value="unclaim_item">
                    <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($selectedItem['id']); ?>">
                    <input type="hidden" name="return_to" value="details">
                    <button type="submit" class="btn-outline-maroon btn-full">Release Claim</button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($page == 'profile'): ?>
      <?php
        $targetEmail = isset($_GET['user']) ? strtolower(trim($_GET['user'])) : $userEmail;
        $profView = getProfileData($users, $targetEmail, 'PUP Student');
        $profProgram = normalizeProgramName($profView['course'] ?? '');
        $profRating = getSellerRatingSummary($users, $listings, $targetEmail);
        $userListings = array_values(array_filter($listings, function ($item) use ($targetEmail, $userEmail, $isAdmin) {
          if (strtolower($item['owner_email'] ?? '') != $targetEmail) {
            return false;
          }
          if (!empty($item['hidden_by_admin']) && !$isAdmin && $targetEmail != $userEmail) {
            return false;
          }
          return true;
        }));
      ?>
      <section class="panel">
        <div class="details-topbar" style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
          <a href="index.php?page=marketplace" class="btn-light">&larr; Back to Marketplace</a>
          <?php if ($targetEmail != $userEmail): ?>
            <button type="button" class="btn-danger" onclick="document.getElementById('reportAccountBox').classList.toggle('is-hidden')">
              Report User
            </button>
          <?php endif; ?>
        </div>

        <?php if ($targetEmail != $userEmail): ?>
          <div id="reportAccountBox" class="report-panel is-hidden">
            <h4>Report Account: <?php echo htmlspecialchars($profView['username']); ?></h4>
            <form method="POST" action="index.php?page=profile&user=<?php echo urlencode($targetEmail); ?>">
              <input type="hidden" name="action" value="submit_report">
              <input type="hidden" name="target_type" value="account">
              <input type="hidden" name="target_id" value="<?php echo htmlspecialchars($targetEmail); ?>">
              <input type="hidden" name="target_label" value="<?php echo htmlspecialchars($profView['username'] . ' (' . $targetEmail . ')'); ?>">

              <div class="form-two-col">
                <label>
                  Reason
                  <select name="reason">
                    <option value="Troll / Harassment">Troll / Harassment</option>
                    <option value="No-Show / Fake Transaction">No-Show / Fake Transaction</option>
                    <option value="Spam">Spam</option>
                  </select>
                </label>
                <label>
                  Notes
                  <input type="text" name="details" placeholder="Optional details...">
                </label>
              </div>
              <button type="submit" class="btn-danger">Submit Account Report</button>
            </form>
          </div>
        <?php endif; ?>

        <div class="profile-hero">
          <div class="profile-hero-left">
            <?php if ($profView['avatar'] != '' && file_exists(__DIR__ . '/' . $profView['avatar'])): ?>
              <img src="<?php echo htmlspecialchars($profView['avatar']); ?>" alt="Avatar" class="profile-avatar-lg">
            <?php else: ?>
              <div class="profile-avatar-fallback-lg"><?php echo strtoupper(substr($profView['username'], 0, 1)); ?></div>
            <?php endif; ?>

            <div>
              <span class="badge-maroon">Student Profile</span>
              <h2 class="profile-title"><?php echo htmlspecialchars($profView['username']); ?></h2>
              <p class="profile-meta-line">
                <strong>Program:</strong> <?php echo $profProgram != '' ? htmlspecialchars($profProgram) : 'Not set'; ?>
              </p>
              <p class="profile-meta-line"><?php echo renderStarsHtml($profRating['avg'], $profRating['count']); ?></p>
            </div>
          </div>

          <?php if ($targetEmail == $userEmail): ?>
            <a href="index.php?page=settings" class="btn-maroon">Edit Settings</a>
          <?php endif; ?>
        </div>

        <div class="card-meta" style="margin-top: 16px;">
          <p><strong>PUP Webmail:</strong> <?php echo htmlspecialchars($profView['email']); ?></p>
          <?php if ($profView['facebook'] != ''): ?>
            <p><strong>Facebook:</strong> <?php echo htmlspecialchars($profView['facebook']); ?></p>
          <?php endif; ?>
          <?php if ($profView['discord'] != ''): ?>
            <p><strong>Discord:</strong> <?php echo htmlspecialchars($profView['discord']); ?></p>
          <?php endif; ?>
          <?php if ($profView['instagram'] != ''): ?>
            <p><strong>Instagram:</strong> <?php echo htmlspecialchars($profView['instagram']); ?></p>
          <?php endif; ?>
          <?php if ($profView['other_platform'] != '' || $profView['other_handle'] != ''): ?>
            <p>
              <strong><?php echo htmlspecialchars($profView['other_platform'] != '' ? $profView['other_platform'] : 'Other Contact'); ?>:</strong>
              <?php echo htmlspecialchars($profView['other_handle']); ?>
            </p>
          <?php endif; ?>
        </div>

        <div class="section-head" style="margin-top: 24px;">
          <div>
            <span class="badge-maroon">Listings</span>
            <h2>Posts by <?php echo htmlspecialchars($profView['username']); ?></h2>
          </div>
          <span class="count-tag"><?php echo count($userListings); ?> posts</span>
        </div>

        <?php if (count($userListings) == 0): ?>
          <div class="empty-box">
            <p>No listings posted by this user.</p>
          </div>
        <?php else: ?>
          <div class="cards-grid">
            <?php foreach ($userListings as $item): ?>
              <?php
                $itemImages = getItemImages($item);
                $coverImg = (count($itemImages) > 0) ? $itemImages[0] : $fallbackImage;
                $isHiddenByAdmin = !empty($item['hidden_by_admin']);
                $isClaimed = ($item['status'] != 'Available');
                $detailUrl = 'index.php?page=details&id=' . urlencode($item['id']);
                $itemSpot = !empty($item['meetup_spot']) ? $item['meetup_spot'] : 'PUP Main Building';
              ?>
              <article class="scrap-card <?php if ($isClaimed || $isHiddenByAdmin) echo 'is-claimed'; ?>">
                <a href="<?php echo $detailUrl; ?>" class="card-img-link">
                  <div class="card-img-wrap">
                    <img src="<?php echo htmlspecialchars($coverImg); ?>" alt="<?php echo htmlspecialchars($item['title']); ?>">
                    <span class="status-chip <?php echo ($isClaimed || $isHiddenByAdmin) ? 'chip-sold' : 'chip-avail'; ?>">
                      <?php echo htmlspecialchars($isHiddenByAdmin ? 'Removed by Admin' : $item['status']); ?>
                    </span>
                  </div>
                </a>
                <div class="card-body">
                  <span class="type-label"><?php echo htmlspecialchars($item['type']); ?></span>
                  <h3>
                    <a href="<?php echo $detailUrl; ?>" class="card-title-link">
                      <?php echo htmlspecialchars($item['title']); ?>
                    </a>
                  </h3>
                  <p class="card-desc"><?php echo htmlspecialchars($item['description']); ?></p>
                  <div class="card-meta">
                    <p><strong>Offer:</strong> <?php echo htmlspecialchars($item['offer']); ?></p>
                    <p><strong>Meetup:</strong> <?php echo htmlspecialchars($itemSpot); ?></p>
                  </div>
                  <div class="card-buttons">
                    <a href="<?php echo $detailUrl; ?>" class="btn-maroon btn-full">View Details</a>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($page == 'post'): ?>
      <?php
        $quickConditions = ['Brand New', 'Slightly Used'];
        $extraPresetTags = array_values(array_diff($presetTags, $quickConditions));
      ?>
      <section class="panel scrap-modal-card">
        <div class="scrap-modal-head">
          <div>
            <h2>Post Leftover Project Material</h2>
            <p class="scrap-modal-sub">Fill in the required fields, pick at least one tag, and add optional notes if needed.</p>
          </div>
          <a href="index.php?page=marketplace" class="scrap-close-btn" title="Back to Marketplace" aria-label="Close">&times;</a>
        </div>

        <?php if ($needsGuidelinesModal): ?>
          <div class="empty-box">
            <p>Please accept the <strong>Community Guidelines</strong> first before publishing a listing on ScrapHub.</p>
            <button type="button" class="btn-maroon" onclick="openGuidelinesModal()">Review Community Guidelines</button>
          </div>
        <?php else: ?>
          <form method="POST" action="index.php?page=post" enctype="multipart/form-data" id="postScrapForm">
            <input type="hidden" name="action" value="create_post">

            <div class="upload-priority-block">
              <div class="tag-builder-top">
                <span class="field-caps-label">PHOTO UPLOAD <span class="req-star">*</span></span>
                <span class="tag-selected-counter">Required: JPG, PNG, WEBP, or GIF</span>
              </div>
              <label class="dropzone-box dropzone-hero" id="scrapDropzone" for="itemImageInput">
                <input type="file" name="item_images[]" id="itemImageInput" accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif" multiple class="sr-only">
                <span class="dropzone-prompt">[Click or Drop Photos Here]</span>
                <span class="dropzone-hint">At least 1 photo is required. Show angles, measurements, or leftover parts clearly.</span>
              </label>
              <div class="multi-preview-grid" id="multiPreviewGrid" style="margin-top: 12px; margin-bottom: 0;"></div>
            </div>

            <div class="form-two-col">
              <label>
                ITEM TITLE <span class="req-star">*</span>
                <input type="text" name="title" id="postTitleInput" placeholder="e.g., Unused 1/2 Illustration Board or Cat6 Patch Cable" required>
              </label>

              <label for="listingTypeSelect">
                LISTING TYPE <span class="req-star">*</span>
                <select name="type" id="listingTypeSelect" required>
                  <option value="For Trade">For Trade</option>
                  <option value="Budget Sell">Budget Sell</option>
                  <option value="Freebie">Freebie</option>
                </select>
              </label>
            </div>

            <div class="form-two-col">
              <label id="offerFieldLabel" for="offerInput">
                <span id="offerLabelText">TRADE OFFER <span class="req-star">*</span></span>
                <input type="text" name="offer" id="offerInput" placeholder="e.g., Swap for breadboard parts or cutter blades" required>
              </label>

              <label for="meetupSpotSelect">
                CAMPUS MEETUP SPOT <span class="req-star">*</span>
                <select name="meetup_spot" id="meetupSpotSelect" required>
                  <?php foreach ($meetupSpots as $spot): ?>
                    <option value="<?php echo htmlspecialchars($spot); ?>"><?php echo htmlspecialchars($spot); ?></option>
                  <?php endforeach; ?>
                </select>
              </label>
            </div>

            <div class="tag-builder-box">
              <div class="tag-builder-top">
                <span class="field-caps-label">SELECT AT LEAST ONE TAG <span class="req-star">*</span></span>
                <span class="tag-selected-counter" id="tagSelectedCounter">0 selected</span>
              </div>

              <div class="toggle-chip-group" id="presetChipGroup">
                <?php foreach ($extraPresetTags as $tag): ?>
                  <label class="toggle-chip">
                    <input type="checkbox" name="tags[]" value="<?php echo htmlspecialchars($tag); ?>" class="scrap-tag-input">
                    <span><?php echo htmlspecialchars($tag); ?></span>
                  </label>
                <?php endforeach; ?>
              </div>

              <div class="custom-tag-row">
                <input type="text" id="customTagInput" placeholder="Other custom tag (e.g., A4 Vellum, Cutter, Cat6)..." maxlength="32">
                <button type="button" class="btn-outline-maroon btn-sm-pill" id="addCustomTagBtn">+ Add Tag</button>
              </div>
              <div class="custom-tags-list" id="customTagsList"></div>
            </div>

            <div class="compact-meta-grid">
              <div class="condition-compact-box">
                <span class="field-caps-label" style="display: block; margin-bottom: 8px;">CONDITION</span>
                <div class="condition-chip-row">
                  <?php foreach ($quickConditions as $cond): ?>
                    <label class="toggle-chip condition-chip">
                      <input type="checkbox" name="tags[]" value="<?php echo htmlspecialchars($cond); ?>" class="scrap-tag-input">
                      <span><?php echo htmlspecialchars($cond); ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>

              <label style="margin-bottom: 0;">
                POSTED BY <span class="req-star">*</span>
                <input type="text" name="posted_by" id="postedByInput" value="<?php echo htmlspecialchars($userName); ?>" required>
              </label>
            </div>

            <label style="margin-top: 14px;" for="descriptionTextarea">
              CONDITION &amp; MEETUP NOTES (OPTIONAL)
              <textarea name="description" id="descriptionTextarea" rows="4" placeholder="Optional: add extra notes on condition, exact measurements, or meetup times."></textarea>
            </label>

            <div class="scrap-modal-footer">
              <a href="index.php?page=marketplace" class="btn-light">Cancel</a>
              <button type="submit" class="btn-maroon" id="openDetailsCheckBtn">Publish Listing</button>
            </div>
          </form>
        <?php endif; ?>
      </section>

    <?php elseif ($page == 'edit' && $editingItem != null): ?>
      <?php
        $editTags = isset($editingItem['tags']) && is_array($editingItem['tags']) ? $editingItem['tags'] : [];
        $editSpot = !empty($editingItem['meetup_spot']) ? $editingItem['meetup_spot'] : 'PUP Main Building';
        $editExistingImgs = getItemImages($editingItem);
      ?>
      <section class="panel scrap-modal-card" id="editScrapSection" data-existing-count="<?php echo count($editExistingImgs); ?>">
        <div class="scrap-modal-head">
          <div>
            <h2>Edit Scrap Post</h2>
            <p class="scrap-modal-sub">Update listing details, manage photos (at least 1 photo is required), and save.</p>
          </div>
          <a href="index.php?page=locker" class="scrap-close-btn" title="Back to Locker" aria-label="Close">&times;</a>
        </div>

        <form method="POST" action="index.php?page=edit&amp;id=<?php echo urlencode($editingItem['id']); ?>" enctype="multipart/form-data" id="editScrapForm">
          <input type="hidden" name="action" value="update_post">
          <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($editingItem['id']); ?>">

          <div class="upload-priority-block" style="margin-bottom: 14px;">
            <div class="tag-builder-top">
              <span class="field-caps-label">CURRENT PHOTOS <span class="req-star">*</span></span>
              <span class="tag-selected-counter" id="editPhotoCountBadge"><?php echo count($editExistingImgs); ?> photo(s) after save</span>
            </div>

            <?php if (count($editExistingImgs) > 0): ?>
              <div class="multi-preview-grid" style="margin-top: 10px; margin-bottom: 0;">
                <?php foreach ($editExistingImgs as $eIdx => $eImg): ?>
                  <label class="toggle-chip" style="display: flex; flex-direction: column; align-items: stretch; gap: 8px; padding: 8px; border-radius: 12px; cursor: pointer;">
                    <img src="<?php echo htmlspecialchars($eImg); ?>" alt="Existing photo <?php echo $eIdx + 1; ?>" style="width: 100%; height: 120px; object-fit: cover; border-radius: 8px; display: block;">
                    <span style="display: flex; align-items: center; justify-content: space-between; gap: 6px; font-size: 0.85rem;">
                      <span>Remove photo</span>
                      <input type="checkbox" name="remove_images[]" value="<?php echo htmlspecialchars($eImg); ?>" class="edit-remove-photo-check">
                    </span>
                  </label>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <p class="dropzone-hint" style="margin-top: 8px;">No saved photos on file yet. Add at least 1 photo below before saving.</p>
            <?php endif; ?>
          </div>

          <div class="upload-priority-block">
            <div class="tag-builder-top">
              <span class="field-caps-label">ADD MORE PHOTOS (OPTIONAL)</span>
              <span class="tag-selected-counter">JPG, PNG, WEBP, or GIF</span>
            </div>
            <label class="dropzone-box dropzone-hero" id="scrapDropzone" for="itemImageInput">
              <input type="file" name="item_images[]" id="itemImageInput" accept=".jpg,.jpeg,.png,.webp,.gif,image/jpeg,image/png,image/webp,image/gif" multiple class="sr-only">
              <span class="dropzone-prompt">[Click or Drop Additional Photos Here]</span>
              <span class="dropzone-hint">New photos are added when you save. At least 1 photo must remain in total.</span>
            </label>
            <div class="multi-preview-grid" id="multiPreviewGrid" style="margin-top: 12px; margin-bottom: 0;"></div>
          </div>

          <div class="form-two-col">
            <label>
              Item Title
              <input type="text" name="title" value="<?php echo htmlspecialchars($editingItem['title']); ?>" required>
            </label>

            <label>
              Listing Type
              <select name="type">
                <?php foreach ($listingTypes as $lType): ?>
                  <option value="<?php echo htmlspecialchars($lType); ?>" <?php if (($editingItem['type'] ?? '') == $lType) echo 'selected'; ?>>
                    <?php echo htmlspecialchars($lType); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>

          <div class="form-two-col">
            <label>
              Price or Trade Offer
              <input type="text" name="offer" value="<?php echo htmlspecialchars($editingItem['offer'] ?? ''); ?>">
            </label>

            <label>
              Campus Meetup Spot
              <select name="meetup_spot">
                <?php foreach ($meetupSpots as $spot): ?>
                  <option value="<?php echo htmlspecialchars($spot); ?>" <?php if ($editSpot == $spot) echo 'selected'; ?>>
                    <?php echo htmlspecialchars($spot); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>

          <label>
            Posted By
            <input type="text" name="posted_by" value="<?php echo htmlspecialchars($editingItem['posted_by'] ?? $userName); ?>">
          </label>

          <label>
            Short Description &amp; Meetup Note (Optional)
            <textarea name="description" rows="4"><?php echo htmlspecialchars($editingItem['description'] ?? ''); ?></textarea>
          </label>

          <fieldset class="tag-fieldset">
            <legend>Select Preset Tags</legend>
            <div class="tag-options">
              <?php foreach ($presetTags as $tag): ?>
                <label class="tag-option">
                  <input type="checkbox" name="tags[]" value="<?php echo htmlspecialchars($tag); ?>" <?php if (in_array($tag, $editTags)) echo 'checked'; ?>>
                  <span><?php echo htmlspecialchars($tag); ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </fieldset>

          <div class="scrap-modal-footer">
            <a href="index.php?page=locker" class="btn-light">Cancel</a>
            <button type="submit" class="btn-maroon">Save Changes</button>
          </div>
        </form>
      </section>

    <?php elseif ($page == 'locker'): ?>
      <section class="panel">
        <div class="section-head">
          <div>
            <span class="badge-maroon">Your Inventory</span>
            <h2>My Locker</h2>
          </div>
          <a href="index.php?page=post" class="btn-maroon">+ New Post</a>
        </div>

        <p class="locker-intro">
          Track the scraps you posted with <strong><?php echo htmlspecialchars($userEmail); ?></strong>. Edit active posts, inspect claimers, mark transactions done, or remove old posts.
        </p>

        <?php if (count($myItems) == 0): ?>
          <div class="empty-box">
            <p>Your locker is currently empty. You haven't posted any scraps yet.</p>
            <a href="index.php?page=post" class="btn-maroon">Post Your First Scrap</a>
          </div>
        <?php else: ?>
          <div class="locker-list">
            <?php foreach ($myItems as $item): ?>
              <?php
                $itemImages = getItemImages($item);
                $coverImg = (count($itemImages) > 0) ? $itemImages[0] : $fallbackImage;
                $isHiddenByAdmin = !empty($item['hidden_by_admin']);
                $modReason = trim((string)($item['moderation_reason'] ?? 'Off-topic / Not a scrap material'));
                $itemOpenReports = $openReportsByPost[$item['id']] ?? [];
                $isClaimed = ($item['status'] != 'Available');
                $isDone = !empty($item['transaction_done']);
                $isLocked = isPostLockedFromEdit($item);
                $detailUrl = 'index.php?page=details&id=' . urlencode($item['id']);
                $editUrl = 'index.php?page=edit&id=' . urlencode($item['id']);
                $itemSpot = !empty($item['meetup_spot']) ? $item['meetup_spot'] : 'PUP Main Building';
                $claimerEmail = trim($item['claimed_by'] ?? '');
                $claimerProf = ($claimerEmail != '') ? getProfileData($users, $claimerEmail, $claimerEmail) : null;
                $claimerProgram = ($claimerProf != null) ? normalizeProgramName($claimerProf['course'] ?? '') : '';
              ?>
              <div class="locker-row">
                <a href="<?php echo $detailUrl; ?>">
                  <img src="<?php echo htmlspecialchars($coverImg); ?>" alt="<?php echo htmlspecialchars($item['title']); ?>" class="locker-thumb">
                </a>

                <div class="locker-info">
                  <div class="locker-top-line">
                    <span class="type-label"><?php echo htmlspecialchars($item['type']); ?></span>
                    <?php if ($isHiddenByAdmin): ?>
                      <span class="status-chip chip-sold">Removed by Admin</span>
                    <?php elseif (count($itemOpenReports) > 0): ?>
                      <span class="status-chip chip-pending">Flagged for Review</span>
                      <span class="status-chip <?php echo $isClaimed ? 'chip-sold' : 'chip-avail'; ?>">
                        <?php echo htmlspecialchars($item['status']); ?>
                      </span>
                    <?php else: ?>
                      <span class="status-chip <?php echo $isClaimed ? 'chip-sold' : 'chip-avail'; ?>">
                        <?php echo htmlspecialchars($item['status']); ?>
                      </span>
                    <?php endif; ?>
                  </div>
                  <h3>
                    <a href="<?php echo $detailUrl; ?>" class="card-title-link">
                      <?php echo htmlspecialchars($item['title']); ?>
                    </a>
                  </h3>
                  <p><?php echo htmlspecialchars($item['offer']); ?> &bull; <?php echo htmlspecialchars($itemSpot); ?> &bull; <?php echo count($itemImages); ?> photo(s)</p>

                  <?php if ($isHiddenByAdmin): ?>
                    <div class="claimer-box" style="border-left: 3px solid #9e1b1b; background: #fff4f4;">
                      <strong>Removed by Admin:</strong> <?php echo htmlspecialchars($modReason); ?>
                      <?php if (!empty($item['moderated_at'])): ?>
                        <span>&bull; <?php echo htmlspecialchars(formatPostTime($item['moderated_at'])); ?></span>
                      <?php endif; ?>
                      <div style="margin-top: 4px; font-size: 0.85rem; color: #6e4b4b;">
                        This post is hidden from the Marketplace and other students' profiles.
                      </div>
                    </div>
                  <?php elseif (count($itemOpenReports) > 0): ?>
                    <?php $latestRep = $itemOpenReports[0]; ?>
                    <div class="claimer-box" style="border-left: 3px solid #b45309; background: #fffbeb;">
                      <strong>Reported for Review:</strong> <?php echo htmlspecialchars($latestRep['reason'] ?? 'Community Guidelines Check'); ?>
                      <?php if (!empty($latestRep['details'])): ?>
                        <span>- "<?php echo htmlspecialchars($latestRep['details']); ?>"</span>
                      <?php endif; ?>
                      <div style="margin-top: 4px; font-size: 0.85rem; color: #78350f;">
                        A moderator is reviewing this listing (<?php echo count($itemOpenReports); ?> open report<?php echo count($itemOpenReports) > 1 ? 's' : ''; ?>).
                      </div>
                    </div>
                  <?php endif; ?>

                  <?php if ($claimerProf != null): ?>
                    <div class="claimer-box">
                      <strong>Claimed by:</strong>
                      <a href="index.php?page=profile&user=<?php echo urlencode($claimerProf['email']); ?>" class="inline-seller-link">
                        <?php echo htmlspecialchars($claimerProf['username']); ?>
                      </a>
                      <span>(<?php echo htmlspecialchars($claimerProf['email']); ?>)</span>
                      <?php if ($claimerProgram != ''): ?>
                        <span>&bull; <?php echo htmlspecialchars($claimerProgram); ?></span>
                      <?php endif; ?>
                      <?php if ($claimerProf['facebook'] != ''): ?>
                        <span>&bull; FB: <?php echo htmlspecialchars($claimerProf['facebook']); ?></span>
                      <?php endif; ?>
                      <?php if ($claimerProf['discord'] != ''): ?>
                        <span>&bull; Discord: <?php echo htmlspecialchars($claimerProf['discord']); ?></span>
                      <?php endif; ?>
                      <?php if ($claimerProf['instagram'] != ''): ?>
                        <span>&bull; IG: <?php echo htmlspecialchars($claimerProf['instagram']); ?></span>
                      <?php endif; ?>
                      <?php if ($claimerProf['other_platform'] != '' || $claimerProf['other_handle'] != ''): ?>
                        <span>&bull; <?php echo htmlspecialchars($claimerProf['other_platform'] != '' ? $claimerProf['other_platform'] : 'Other'); ?>: <?php echo htmlspecialchars($claimerProf['other_handle']); ?></span>
                      <?php endif; ?>
                    </div>
                  <?php elseif ($isClaimed && !$isHiddenByAdmin): ?>
                    <div class="claimer-box">
                      <strong>Marked as claimed</strong> (no buyer webmail recorded).
                    </div>
                  <?php endif; ?>

                  <?php if (isset($item['buyer_rating']) && is_numeric($item['buyer_rating']) && (int)$item['buyer_rating'] >= 1): ?>
                    <div class="claimer-box">
                      <strong>Buyer Rating:</strong> <?php echo renderStarsHtml((int)$item['buyer_rating'], 1); ?>
                    </div>
                  <?php endif; ?>
                </div>

                <div class="locker-controls">
                  <?php if (!$isHiddenByAdmin): ?>
                    <?php if (!$isLocked): ?>
                      <a href="<?php echo $editUrl; ?>" class="btn-light">Edit</a>
                    <?php endif; ?>

                    <?php if ($isClaimed && !$isDone): ?>
                      <form method="POST" action="index.php?page=locker" data-confirm-title="Reopen Post" data-confirm-message="Reopen this listing as Available and release the current claim?" data-confirm-btn="Reopen Post">
                        <input type="hidden" name="action" value="reopen_post">
                        <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                        <button type="submit" class="btn-outline-maroon">Reopen Post</button>
                      </form>
                    <?php endif; ?>

                    <?php if ($claimerEmail != '' && !$isDone): ?>
                      <form method="POST" action="index.php?page=locker" data-confirm-title="Mark Transaction Done" data-confirm-message="Mark this transaction as done so the buyer can review it?" data-confirm-btn="Mark Done">
                        <input type="hidden" name="action" value="mark_transaction_done">
                        <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                        <button type="submit" class="btn-maroon">Mark Transaction Done</button>
                      </form>
                    <?php elseif (!$isDone): ?>
                      <form method="POST" action="index.php?page=locker" data-confirm-title="Update Status" data-confirm-message="Are you sure you want to toggle this listing's status?" data-confirm-btn="Confirm">
                        <input type="hidden" name="action" value="toggle_status">
                        <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                        <button type="submit" class="btn-outline-maroon">
                          <?php echo $isClaimed ? 'Mark Available' : 'Mark Claimed'; ?>
                        </button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>

                  <form method="POST" action="index.php?page=locker" data-confirm-title="Remove Post" data-confirm-message="Are you sure you want to remove this post?" data-confirm-btn="Remove">
                    <input type="hidden" name="action" value="delete_item">
                    <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                    <button type="submit" class="btn-danger">Remove</button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="section-head" style="margin-top: 28px;">
          <div>
            <span class="badge-maroon">Claimed Items</span>
            <h2>Claimed by Me</h2>
          </div>
          <span class="count-tag">
            <?php echo count($claimedByMe); ?> claimed
            <?php if ($pendingReviewCount > 0): ?>
              &bull; <?php echo $pendingReviewCount; ?> pending review
            <?php endif; ?>
          </span>
        </div>

        <?php if (count($claimedByMe) == 0): ?>
          <div class="empty-box">
            <p>You haven't claimed any listings from other students yet.</p>
          </div>
        <?php else: ?>
          <div class="locker-list">
            <?php foreach ($claimedByMe as $item): ?>
              <?php
                $itemImages = getItemImages($item);
                $coverImg = (count($itemImages) > 0) ? $itemImages[0] : $fallbackImage;
                $detailUrl = 'index.php?page=details&id=' . urlencode($item['id']);
                $itemSpot = !empty($item['meetup_spot']) ? $item['meetup_spot'] : 'PUP Main Building';
                $isDone = !empty($item['transaction_done']);
                $hasRating = isset($item['buyer_rating']) && is_numeric($item['buyer_rating']) && (int)$item['buyer_rating'] >= 1;
                $isPendingReview = $isDone && !$hasRating;
              ?>
              <div class="locker-row">
                <a href="<?php echo $detailUrl; ?>">
                  <img src="<?php echo htmlspecialchars($coverImg); ?>" alt="<?php echo htmlspecialchars($item['title']); ?>" class="locker-thumb">
                </a>

                <div class="locker-info">
                  <div class="locker-top-line">
                    <span class="type-label"><?php echo htmlspecialchars($item['type']); ?></span>
                    <?php if ($isPendingReview): ?>
                      <span class="status-chip chip-pending">Pending Review</span>
                    <?php elseif ($hasRating): ?>
                      <span class="status-chip chip-avail">Reviewed</span>
                    <?php else: ?>
                      <span class="status-chip chip-sold">Claimed by You</span>
                    <?php endif; ?>
                  </div>
                  <h3>
                    <a href="<?php echo $detailUrl; ?>" class="card-title-link">
                      <?php echo htmlspecialchars($item['title']); ?>
                    </a>
                  </h3>
                  <p><?php echo htmlspecialchars($item['offer']); ?> &bull; <?php echo htmlspecialchars($itemSpot); ?> &bull; Posted by <?php echo htmlspecialchars($item['posted_by']); ?></p>

                  <?php if ($isPendingReview): ?>
                    <form method="POST" action="index.php?page=locker" class="rating-form-box">
                      <input type="hidden" name="action" value="submit_rating">
                      <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                      <span class="rating-prompt">Seller marked transaction done. Rate your experience:</span>
                      <div class="star-input-row">
                        <?php for ($s = 1; $s <= 5; $s++): ?>
                          <label class="star-radio-label">
                            <input type="radio" name="rating" value="<?php echo $s; ?>" required>
                            <span><?php echo $s; ?> &#9733;</span>
                          </label>
                        <?php endfor; ?>
                        <button type="submit" class="btn-maroon btn-sm-pill">Submit Review</button>
                      </div>
                    </form>
                  <?php elseif ($hasRating): ?>
                    <div class="claimer-box">
                      <strong>Your Review:</strong> <?php echo renderStarsHtml((int)$item['buyer_rating'], 1); ?>
                    </div>
                  <?php else: ?>
                    <div class="claimer-box">
                      Waiting for seller to mark the transaction done before review unlocks.
                    </div>
                  <?php endif; ?>
                </div>

                <div class="locker-controls">
                  <a href="<?php echo $detailUrl; ?>" class="btn-light">Open</a>

                  <?php if (!$isDone): ?>
                    <form method="POST" action="index.php?page=locker" data-confirm-title="Release Claim" data-confirm-message="Are you sure you want to unclaim this item and make it Available again?" data-confirm-btn="Unclaim">
                      <input type="hidden" name="action" value="unclaim_item">
                      <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                      <button type="submit" class="btn-outline-maroon">Unclaim</button>
                    </form>
                  <?php endif; ?>

                  <?php if ($hasRating): ?>
                    <form method="POST" action="index.php?page=locker" data-confirm-title="Remove from History" data-confirm-message="Are you sure you want to remove this listing from your Claimed by Me history?" data-confirm-btn="Remove">
                      <input type="hidden" name="action" value="delete_history_item">
                      <input type="hidden" name="item_id" value="<?php echo htmlspecialchars($item['id']); ?>">
                      <button type="submit" class="btn-danger">Remove</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

    <?php elseif ($page == 'settings'): ?>
      <?php $currentProgram = normalizeProgramName($currentUser['course'] ?? ''); ?>
      <section class="panel form-container">
        <div class="section-head">
          <div>
            <span class="badge-maroon">Account</span>
            <h2>Account Settings</h2>
          </div>
        </div>

        <form method="POST" action="index.php?page=settings" enctype="multipart/form-data" id="settingsForm">
          <input type="hidden" name="action" value="update_settings">

          <div class="settings-avatar-row">
            <?php if ($currentUser['avatar'] != '' && file_exists(__DIR__ . '/' . $currentUser['avatar'])): ?>
              <img src="<?php echo htmlspecialchars($currentUser['avatar']); ?>" alt="Avatar" class="profile-avatar-lg" id="settingsAvatarPreview">
            <?php else: ?>
              <div class="profile-avatar-fallback-lg" id="settingsAvatarFallback"><?php echo strtoupper(substr($userName, 0, 1)); ?></div>
            <?php endif; ?>

            <div class="avatar-picker-col">
              <span class="field-caps-label" style="display: block; margin-bottom: 6px;">PROFILE PICTURE (JPG, PNG, WEBP, OR GIF)</span>
              <div class="avatar-picker-bar">
                <label for="avatarFileInput" class="btn-outline-maroon avatar-choose-btn">
                  Choose Profile Picture
                </label>
                <input type="file" name="avatar" id="avatarFileInput" accept=".jpg,.jpeg,.png,.webp,.gif,image/*" class="sr-only">
                <span id="avatarFileName" class="avatar-file-status">No new file chosen</span>
              </div>
            </div>
          </div>

          <div class="form-two-col">
            <label>
              Username
              <input type="text" name="username" value="<?php echo htmlspecialchars($currentUser['username']); ?>" required>
            </label>
            <label>
              Program
              <input type="text" name="course" placeholder="e.g., BSIT, BS Arch, BSECE" value="<?php echo htmlspecialchars($currentProgram); ?>">
            </label>
          </div>

          <label>
            Facebook
            <input type="text" name="facebook" placeholder="e.g., fb.me/yourname or full profile link" value="<?php echo htmlspecialchars($currentUser['facebook']); ?>">
          </label>

          <div class="form-two-col">
            <label>
              Discord
              <input type="text" name="discord" placeholder="e.g., @yourusername" value="<?php echo htmlspecialchars($currentUser['discord']); ?>">
            </label>
            <label>
              Instagram
              <input type="text" name="instagram" placeholder="e.g., @yourhandle" value="<?php echo htmlspecialchars($currentUser['instagram']); ?>">
            </label>
          </div>

          <div class="form-two-col">
            <label>
              Other Contact (Platform / App)
              <input type="text" name="other_platform" placeholder="e.g., Telegram, Viber, SMS" value="<?php echo htmlspecialchars($currentUser['other_platform']); ?>">
            </label>
            <label>
              Other Contact (Handle / Link / Number)
              <input type="text" name="other_handle" placeholder="e.g., @username or 09xx..." value="<?php echo htmlspecialchars($currentUser['other_handle']); ?>">
            </label>
          </div>
        </form>

        <div class="settings-actions-bar">
          <div class="settings-actions-left">
            <button type="submit" form="settingsForm" class="btn-maroon">Save Settings</button>
            <a href="index.php?page=profile&user=<?php echo urlencode($userEmail); ?>" class="btn-outline-maroon">My Profile</a>
          </div>

          <a href="index.php?action=logout" class="btn-danger">Sign Out</a>
        </div>
      </section>

    <?php elseif ($page == 'admin' && $isAdmin): ?>
      <?php
        $hiddenListings = array_values(array_filter($listings, function ($item) {
          return !empty($item['hidden_by_admin']);
        }));
        $activeModListings = array_values(array_filter($listings, function ($item) use ($users) {
          if (!empty($item['hidden_by_admin'])) {
            return false;
          }
          $ownerProf = getProfileData($users, $item['owner_email'] ?? '', $item['posted_by'] ?? 'PUP Student');
          return empty($ownerProf['suspended']);
        }));
      ?>
      <section class="panel">
        <div class="section-head">
          <div>
            <span class="badge-maroon">Moderation</span>
            <h2>Admin View</h2>
          </div>
          <span class="count-tag"><?php echo count($reports); ?> report(s) &bull; <?php echo count($activeModListings); ?> active &bull; <?php echo count($hiddenListings); ?> hidden</span>
        </div>

        <h3 class="settings-subheading">Reports</h3>
        <?php if (count($reports) == 0): ?>
          <div class="empty-box" style="margin-bottom: 20px;">
            <p>No reports submitted yet.</p>
          </div>
        <?php else: ?>
          <div class="locker-list" style="margin-bottom: 24px;">
            <?php foreach ($reports as $rep): ?>
              <?php
                $targetType = $rep['target_type'] ?? 'post';
                $targetId = $rep['target_id'] ?? '';
                $rawLabel = trim((string)($rep['target_label'] ?? ''));

                $displayTitle = $rawLabel;
                $posterEmail = '';
                if (preg_match('/^(.*?)\s*\(([^()]+@[^()]+)\)$/', $rawLabel, $m)) {
                  $displayTitle = trim($m[1]);
                  $posterEmail = strtolower(trim($m[2]));
                }

                $targetExists = false;
                $targetIsHidden = false;
                if ($targetType === 'post') {
                  foreach ($listings as $lst) {
                    if (($lst['id'] ?? '') === $targetId) {
                      $targetExists = true;
                      $targetIsHidden = !empty($lst['hidden_by_admin']);
                      if ($displayTitle === '') $displayTitle = $lst['title'] ?? $targetId;
                      if ($posterEmail === '') $posterEmail = strtolower(trim((string)($lst['owner_email'] ?? '')));
                      break;
                    }
                  }
                } elseif ($targetType === 'account') {
                  $posterEmail = strtolower(trim((string)$targetId));
                  $accProf = getProfileData($users, $posterEmail, $displayTitle !== '' ? $displayTitle : $posterEmail);
                  $displayTitle = $accProf['username'];
                  $targetExists = isset($users[$posterEmail]);
                }

                $reportReason = trim((string)($rep['reason'] ?? ''));
                $reportNote = trim((string)($rep['details'] ?? ''));
              ?>
              <div class="locker-row" style="align-items: flex-start; gap: 18px;">
                <div class="locker-info" style="flex: 1 1 auto; min-width: 0;">
                  <div class="locker-top-line">
                    <span class="type-label"><?php echo htmlspecialchars($targetType); ?></span>
                    <?php if ($reportReason !== ''): ?>
                      <span class="type-label"><?php echo htmlspecialchars($reportReason); ?></span>
                    <?php endif; ?>
                    <span class="status-chip <?php echo (($rep['status'] ?? 'Open') == 'Open') ? 'chip-avail' : 'chip-sold'; ?>">
                      <?php echo htmlspecialchars($rep['status'] ?? 'Open'); ?>
                    </span>
                  </div>

                  <h3 style="margin: 6px 0 4px 0;">
                    <?php echo htmlspecialchars($displayTitle !== '' ? $displayTitle : 'Untitled Listing'); ?>
                  </h3>

                  <p style="margin: 2px 0; color: #4a3f3f;">
                    <strong>Poster's Webmail:</strong>
                    <?php if ($posterEmail !== ''): ?>
                      <a href="index.php?page=profile&user=<?php echo urlencode($posterEmail); ?>" class="inline-seller-link">
                        <?php echo htmlspecialchars($posterEmail); ?>
                      </a>
                    <?php else: ?>
                      <span>Unknown</span>
                    <?php endif; ?>
                  </p>

                  <p style="margin: 4px 0 6px 0; color: #1f1a1a;">
                    <strong>Report Note:</strong>
                    <?php echo $reportNote !== '' ? htmlspecialchars($reportNote) : 'No additional notes provided.'; ?>
                  </p>

                  <p style="margin: 0; font-size: 0.85rem; color: #6e5d5d;">
                    Reported by <?php echo htmlspecialchars($rep['reported_by'] ?? 'Unknown'); ?> &bull; <?php echo htmlspecialchars($rep['date'] ?? ''); ?>
                  </p>
                </div>

                <div style="display: flex; flex-direction: column; align-items: stretch; gap: 10px; width: 250px; flex: 0 0 250px;">
                  <div style="display: flex; align-items: center; gap: 8px;">
                    <?php if ($targetType === 'post'): ?>
                      <?php if ($targetExists && !$targetIsHidden): ?>
                        <a href="index.php?page=details&id=<?php echo urlencode($targetId); ?>" class="btn-outline-maroon" style="white-space: nowrap; flex: 1; text-align: center;">
                          View Post
                        </a>
                      <?php elseif ($targetExists && $targetIsHidden): ?>
                        <span class="btn-light" style="opacity: 0.75; cursor: default; white-space: nowrap; flex: 1; text-align: center;">Hidden in Locker</span>
                      <?php else: ?>
                        <span class="btn-light" style="opacity: 0.65; cursor: default; white-space: nowrap; flex: 1; text-align: center;">Post Deleted</span>
                      <?php endif; ?>
                    <?php elseif ($targetType === 'account'): ?>
                      <a href="index.php?page=profile&user=<?php echo urlencode($targetId); ?>" class="btn-outline-maroon" style="white-space: nowrap; flex: 1; text-align: center;">
                        View Profile
                      </a>
                    <?php endif; ?>

                    <?php if (($rep['status'] ?? 'Open') == 'Open'): ?>
                      <form method="POST" action="index.php?page=admin" style="margin: 0; flex: 1;" data-confirm-title="Resolve Report" data-confirm-message="Are you sure you want to mark this report as resolved?" data-confirm-btn="Yes, Resolve">
                        <input type="hidden" name="action" value="admin_action">
                        <input type="hidden" name="admin_cmd" value="dismiss_report">
                        <input type="hidden" name="report_id" value="<?php echo htmlspecialchars($rep['id']); ?>">
                        <button type="submit" class="btn-light" style="white-space: nowrap; width: 100%;">Resolve</button>
                      </form>
                    <?php else: ?>
                      <form method="POST" action="index.php?page=admin" style="margin: 0; flex: 1;" data-confirm-title="Reopen Report" data-confirm-message="Are you sure you want to reopen this report?" data-confirm-btn="Yes, Reopen">
                        <input type="hidden" name="action" value="admin_action">
                        <input type="hidden" name="admin_cmd" value="reopen_report">
                        <input type="hidden" name="report_id" value="<?php echo htmlspecialchars($rep['id']); ?>">
                        <button type="submit" class="btn-light" style="white-space: nowrap; width: 100%;">Reopen</button>
                      </form>
                    <?php endif; ?>
                  </div>

                  <?php if ($targetType === 'post' && $targetExists && !$targetIsHidden): ?>
                    <button
                      type="button"
                      class="btn-danger open-admin-remove-modal-btn"
                      data-post-id="<?php echo htmlspecialchars($targetId); ?>"
                      data-post-title="<?php echo htmlspecialchars($displayTitle); ?>"
                      data-default-reason="<?php echo htmlspecialchars($reportReason !== '' ? $reportReason : 'Off-topic / Not a scrap material'); ?>"
                      data-return-page="admin"
                      style="white-space: nowrap; width: 100%;"
                    >
                      Remove Post
                    </button>
                  <?php elseif ($targetType === 'account'): ?>
                    <form method="POST" action="index.php?page=admin" style="margin: 0;" data-confirm-title="Toggle Account Suspension" data-confirm-message="Are you sure you want to change the suspension status for <?php echo htmlspecialchars($targetId); ?>?" data-confirm-btn="Yes, Confirm">
                      <input type="hidden" name="action" value="admin_action">
                      <input type="hidden" name="admin_cmd" value="toggle_suspend">
                      <input type="hidden" name="target_email" value="<?php echo htmlspecialchars($targetId); ?>">
                      <button type="submit" class="btn-danger" style="white-space: nowrap; width: 100%;">Toggle Suspend</button>
                    </form>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <h3 class="settings-subheading">Active Listings (<?php echo count($activeModListings); ?>)</h3>
        <?php if (count($activeModListings) == 0): ?>
          <div class="empty-box" style="margin-bottom: 24px;">
            <p>No active listings available right now.</p>
          </div>
        <?php else: ?>
          <div class="locker-list" style="margin-bottom: 24px;">
            <?php foreach ($activeModListings as $aItem): ?>
              <?php
                $aImgs = getItemImages($aItem);
                $aCover = (count($aImgs) > 0) ? $aImgs[0] : $fallbackImage;
                $aSpot = !empty($aItem['meetup_spot']) ? $aItem['meetup_spot'] : 'PUP Main Building';
              ?>
              <div class="locker-row" style="align-items: flex-start; gap: 18px;">
                <a href="index.php?page=details&amp;id=<?php echo urlencode($aItem['id']); ?>">
                  <img src="<?php echo htmlspecialchars($aCover); ?>" alt="<?php echo htmlspecialchars($aItem['title']); ?>" class="locker-thumb">
                </a>
                <div class="locker-info" style="flex: 1 1 auto; min-width: 0;">
                  <div class="locker-top-line">
                    <span class="type-label"><?php echo htmlspecialchars($aItem['type'] ?? 'Listing'); ?></span>
                    <span class="status-chip <?php echo (($aItem['status'] ?? 'Available') != 'Available') ? 'chip-sold' : 'chip-avail'; ?>">
                      <?php echo htmlspecialchars($aItem['status'] ?? 'Available'); ?>
                    </span>
                  </div>
                  <h3>
                    <a href="index.php?page=details&amp;id=<?php echo urlencode($aItem['id']); ?>" class="card-title-link">
                      <?php echo htmlspecialchars($aItem['title']); ?>
                    </a>
                  </h3>
                  <p>
                    <strong>Owner:</strong> <?php echo htmlspecialchars($aItem['posted_by'] ?? 'PUP Student'); ?>
                    (<?php echo htmlspecialchars($aItem['owner_email'] ?? ''); ?>) &bull; <?php echo htmlspecialchars($aSpot); ?>
                  </p>
                </div>
                <div style="display: flex; align-items: center; gap: 8px; flex: 0 0 auto;">
                  <a href="index.php?page=details&amp;id=<?php echo urlencode($aItem['id']); ?>" class="btn-outline-maroon" style="white-space: nowrap;">View Post</a>
                  <button
                    type="button"
                    class="btn-danger open-admin-remove-modal-btn"
                    data-post-id="<?php echo htmlspecialchars($aItem['id']); ?>"
                    data-post-title="<?php echo htmlspecialchars($aItem['title']); ?>"
                    data-return-page="admin"
                    style="white-space: nowrap;"
                  >
                    Remove Post
                  </button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <h3 class="settings-subheading">Removed / Hidden Listings (<?php echo count($hiddenListings); ?>)</h3>
        <?php if (count($hiddenListings) == 0): ?>
          <div class="empty-box" style="margin-bottom: 24px;">
            <p>No listings are currently hidden by admin action.</p>
          </div>
        <?php else: ?>
          <div class="locker-list" style="margin-bottom: 24px;">
            <?php foreach ($hiddenListings as $hItem): ?>
              <?php
                $hImgs = getItemImages($hItem);
                $hCover = (count($hImgs) > 0) ? $hImgs[0] : $fallbackImage;
                $hReason = trim((string)($hItem['moderation_reason'] ?? 'Off-topic / Not a scrap material'));
              ?>
              <div class="locker-row">
                <img src="<?php echo htmlspecialchars($hCover); ?>" alt="<?php echo htmlspecialchars($hItem['title']); ?>" class="locker-thumb">
                <div class="locker-info">
                  <div class="locker-top-line">
                    <span class="type-label"><?php echo htmlspecialchars($hItem['type'] ?? 'Listing'); ?></span>
                    <span class="status-chip chip-sold">Hidden from Feed</span>
                  </div>
                  <h3><?php echo htmlspecialchars($hItem['title']); ?></h3>
                  <p>
                    <strong>Owner:</strong> <?php echo htmlspecialchars($hItem['posted_by'] ?? 'PUP Student'); ?>
                    (<?php echo htmlspecialchars($hItem['owner_email'] ?? ''); ?>)
                  </p>
                  <p style="margin-top: 4px; color: #9e1b1b;">
                    <strong>Reason:</strong> <?php echo htmlspecialchars($hReason); ?>
                  </p>
                </div>
                <div class="locker-controls">
                  <form method="POST" action="index.php?page=admin" data-confirm-title="Restore Listing" data-confirm-message="Bring this listing back to the public Marketplace feed?" data-confirm-btn="Yes, Restore">
                    <input type="hidden" name="action" value="admin_action">
                    <input type="hidden" name="admin_cmd" value="restore_post">
                    <input type="hidden" name="post_id" value="<?php echo htmlspecialchars($hItem['id']); ?>">
                    <button type="submit" class="btn-outline-maroon">Restore</button>
                  </form>

                  <form method="POST" action="index.php?page=admin" data-confirm-title="Delete Permanently" data-confirm-message="Permanently delete this listing and its uploaded photos from disk?" data-confirm-btn="Delete Forever">
                    <input type="hidden" name="action" value="admin_action">
                    <input type="hidden" name="admin_cmd" value="purge_post">
                    <input type="hidden" name="post_id" value="<?php echo htmlspecialchars($hItem['id']); ?>">
                    <button type="submit" class="btn-danger">Delete Permanently</button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <h3 class="settings-subheading">Support Messages (<?php echo count($supportMsgs); ?>)</h3>
        <?php if (count($supportMsgs) == 0): ?>
          <div class="empty-box">
            <p>No messages sent to support yet.</p>
          </div>
        <?php else: ?>
          <div class="locker-list">
            <?php foreach ($supportMsgs as $m): ?>
              <div class="locker-row">
                <div class="locker-info">
                  <span class="type-label"><?php echo htmlspecialchars($m['date']); ?></span>
                  <h3><?php echo htmlspecialchars($m['subject']); ?></h3>
                  <p><strong>From:</strong> <?php echo htmlspecialchars($m['from_name']); ?> (<?php echo htmlspecialchars($m['from_email']); ?>)</p>
                  <p style="margin-top: 4px; color: #1f1a1a;"><?php echo nl2br(htmlspecialchars($m['message'])); ?></p>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>

  <?php if ($isAdmin): ?>
    <!-- Admin Remove Post Reason Modal -->
    <div id="adminRemovePostModal" class="themed-modal-backdrop is-hidden" role="dialog" aria-modal="true" aria-labelledby="adminRemoveModalTitle">
      <div class="themed-modal-card" style="max-width: 480px;">
        <div class="scrap-modal-head">
          <div>
            <span class="badge-maroon" style="margin-bottom: 6px;">Admin Moderation</span>
            <h3 id="adminRemoveModalTitle">Remove Listing</h3>
            <p class="scrap-modal-sub" id="adminRemovePostSubtitle">Provide a reason note for hiding this listing.</p>
          </div>
          <button type="button" id="closeAdminRemoveModalBtn" class="scrap-close-btn" aria-label="Close Remove Post Modal">&times;</button>
        </div>

        <form method="POST" action="index.php?page=<?php echo htmlspecialchars($page); ?><?php echo ($page === 'details' && isset($_GET['id'])) ? '&amp;id=' . urlencode($_GET['id']) : ''; ?>" id="adminRemovePostForm">
          <input type="hidden" name="action" value="admin_action">
          <input type="hidden" name="admin_cmd" value="remove_post">
          <input type="hidden" name="post_id" id="adminRemovePostId" value="">
          <input type="hidden" name="return_page" id="adminRemoveReturnPage" value="<?php echo htmlspecialchars($page); ?>">

          <label for="adminPresetReasonSelect">
            Quick Reason Preset
            <select id="adminPresetReasonSelect">
              <option value="">-- Choose a preset or type below --</option>
              <?php foreach ($moderationReasons as $mReason): ?>
                <option value="<?php echo htmlspecialchars($mReason); ?>"><?php echo htmlspecialchars($mReason); ?></option>
              <?php endforeach; ?>
            </select>
          </label>

          <label for="adminModReasonInput">
            Reason Note <span class="req-star">*</span>
            <textarea
              name="moderation_reason"
              id="adminModReasonInput"
              rows="3"
              placeholder="Explain why this listing is being removed from the feed..."
              required
            ></textarea>
          </label>

          <div class="scrap-modal-footer">
            <button type="button" id="cancelAdminRemoveModalBtn" class="btn-light">Cancel</button>
            <button type="submit" class="btn-danger">Confirm Remove Post</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($notice != ''): ?>
    <!-- Centered Notice Popup Modal -->
    <div id="noticePopupModal" class="themed-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="noticePopupTitle">
      <div class="themed-modal-card" style="max-width: 440px;">
        <div class="scrap-modal-head">
          <div>
            <span class="badge-maroon" style="margin-bottom: 6px;">Notice</span>
            <h3 id="noticePopupTitle">Update</h3>
          </div>
          <button type="button" id="closeNoticePopupBtn" class="scrap-close-btn" aria-label="Close Notice">&times;</button>
        </div>

        <p class="themed-modal-copy" style="margin-bottom: 18px;"><?php echo htmlspecialchars($notice); ?></p>

        <div class="scrap-modal-footer">
          <button type="button" id="okNoticePopupBtn" class="btn-maroon">Got It</button>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- Community Guidelines Modal (First-Login Mandatory + Re-Readable Anytime) -->
  <div id="guidelinesModal" class="themed-modal-backdrop guidelines-backdrop <?php if (!$needsGuidelinesModal) echo 'is-hidden'; ?>" role="dialog" aria-modal="true" aria-labelledby="guidelinesModalTitle">
    <div class="themed-modal-card guidelines-modal-card">
      <div class="scrap-modal-head">
        <div>
          <span class="badge-maroon" style="margin-bottom: 6px;">Campus Rules</span>
          <h3 id="guidelinesModalTitle">ScrapHub Community Guidelines</h3>
          <p class="scrap-modal-sub">
            <?php echo $needsGuidelinesModal
              ? 'Please review and accept these guidelines before posting or exchanging on ScrapHub.'
              : 'Quick reference for safe and fair material exchanges around PUP Sta. Mesa.'; ?>
          </p>
        </div>
        <?php if (!$needsGuidelinesModal): ?>
          <button type="button" id="closeGuidelinesModalBtn" class="scrap-close-btn" aria-label="Close Guidelines">&times;</button>
        <?php endif; ?>
      </div>

      <div class="guidelines-scroll-box">
        <ol class="guidelines-list">
          <li><strong>Honest Condition &amp; Specs:</strong> Share accurate photos and mention wear, cuts, missing parts, or dimensions up front so fellow students know what they are getting.</li>
          <li><strong>Clear Offers &amp; Pricing:</strong> State whether an item is for trade, budget sell, or freebie, and keep terms clear before meeting up.</li>
          <li><strong>Safe Campus Meetups Only:</strong> Arrange handoffs in public, well-lit campus spots (such as PUP Main Building, Lagoon, CDR, CEA, or COC) and be considerate of each other's class schedules.</li>
          <li><strong>Follow Through on Claims:</strong> Claim items only when you intend to coordinate and pick them up. If plans change, release your claim promptly so others can use the material.</li>
          <li><strong>Respect &amp; Zero Spam:</strong> Keep interactions polite and student-friendly. Do not post spam, misleading listings, or prohibited items, and report issues to Support instead of arguing in threads.</li>
        </ol>
      </div>

      <?php if ($needsGuidelinesModal): ?>
        <div class="scrap-modal-footer" style="justify-content: space-between;">
          <a href="index.php?action=decline_guidelines" class="btn-danger">Decline &amp; Sign Out</a>
          <form method="POST" action="index.php?page=<?php echo htmlspecialchars($page); ?>" style="margin: 0;">
            <input type="hidden" name="action" value="accept_guidelines">
            <button type="submit" class="btn-maroon">I Accept Guidelines</button>
          </form>
        </div>
      <?php else: ?>
        <div class="scrap-modal-footer">
          <button type="button" id="doneGuidelinesBtn" class="btn-maroon">Got It</button>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Pre-Publish Details Confirmation Modal -->
  <div id="listingDetailsConfirmModal" class="themed-modal-backdrop is-hidden" role="dialog" aria-modal="true" aria-labelledby="listingConfirmTitle">
    <div class="themed-modal-card details-confirm-card">
      <div class="scrap-modal-head">
        <div>
          <span class="badge-maroon" style="margin-bottom: 6px;">Quick Double-Check</span>
          <h3 id="listingConfirmTitle">Are your listing details accurate?</h3>
          <p class="scrap-modal-sub">Make sure your item info, offer, and meetup spot look right before publishing.</p>
        </div>
        <button type="button" id="closeDetailsConfirmBtn" class="scrap-close-btn" aria-label="Close Details Check">&times;</button>
      </div>

      <div class="detail-summary-box">
        <div class="detail-summary-row">
          <span class="detail-summary-key">Item Title</span>
          <span class="detail-summary-val" id="confirmTitleVal">-</span>
        </div>
        <div class="detail-summary-row">
          <span class="detail-summary-key">Listing Type</span>
          <span class="detail-summary-val" id="confirmTypeVal">-</span>
        </div>
        <div class="detail-summary-row">
          <span class="detail-summary-key">Offer / Price</span>
          <span class="detail-summary-val" id="confirmOfferVal">-</span>
        </div>
        <div class="detail-summary-row">
          <span class="detail-summary-key">Meetup Spot</span>
          <span class="detail-summary-val" id="confirmSpotVal">-</span>
        </div>
        <div class="detail-summary-row">
          <span class="detail-summary-key">Posted By</span>
          <span class="detail-summary-val" id="confirmPostedByVal">-</span>
        </div>
        <div class="detail-summary-row">
          <span class="detail-summary-key">Selected Tags</span>
          <span class="detail-summary-val" id="confirmTagsVal">None</span>
        </div>
        <div class="detail-summary-row">
          <span class="detail-summary-key">Photos Attached</span>
          <span class="detail-summary-val" id="confirmPhotosVal">0 photo(s)</span>
        </div>
      </div>

      <div>
        <span class="field-caps-label">Condition &amp; Meetup Notes</span>
        <p class="detail-summary-notes" id="confirmNotesVal">No extra notes added.</p>
      </div>

      <div class="scrap-modal-footer">
        <button type="button" id="backToEditListingBtn" class="btn-light">Back to Edit</button>
        <button type="button" id="confirmPublishListingBtn" class="btn-maroon">Yes, Publish Listing</button>
      </div>
    </div>
  </div>

  <!-- Contact Support Modal -->
  <div id="supportModal" class="themed-modal-backdrop is-hidden" role="dialog" aria-modal="true" aria-labelledby="supportModalTitle">
    <div class="themed-modal-card">
      <div class="scrap-modal-head">
        <div>
          <h3 id="supportModalTitle">Contact Support</h3>
          <p class="scrap-modal-sub">Send a message or concern to ScrapHub support.</p>
        </div>
        <button type="button" id="closeSupportModalBtn" class="scrap-close-btn" aria-label="Close Support Modal">&times;</button>
      </div>

      <form method="POST" action="index.php?page=<?php echo htmlspecialchars($page); ?>">
        <input type="hidden" name="action" value="contact_support">
        <input type="hidden" name="return_page" value="<?php echo htmlspecialchars($page); ?>">

        <label>
          Subject
          <input type="text" name="subject" placeholder="e.g., Help, concern, or support inquiry">
        </label>

        <label>
          Message to Support
          <textarea name="message" rows="4" placeholder="Write your message here..." required></textarea>
        </label>

        <div class="scrap-modal-footer">
          <button type="button" id="cancelSupportModalBtn" class="btn-light">Cancel</button>
          <button type="submit" class="btn-maroon">Send Message</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Themed Are You Sure Confirmation Modal -->
  <div id="confirmModal" class="themed-modal-backdrop is-hidden" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
    <div class="themed-modal-card">
      <div class="scrap-modal-head">
        <div>
          <h3 id="confirmModalTitle">Are you sure?</h3>
        </div>
        <button type="button" id="closeConfirmModalBtn" class="scrap-close-btn" aria-label="Close Confirmation">&times;</button>
      </div>

      <p id="confirmModalMessage" class="themed-modal-copy">Are you sure you want to continue?</p>

      <div class="scrap-modal-footer">
        <button type="button" id="cancelConfirmBtn" class="btn-light">Cancel</button>
        <button type="button" id="proceedConfirmBtn" class="btn-danger">Confirm</button>
      </div>
    </div>
  </div>

  <script src="app.js"></script>
  <script>
    const adminRemoveModal = document.getElementById('adminRemovePostModal');
    const closeAdminRemoveModalBtn = document.getElementById('closeAdminRemoveModalBtn');
    const cancelAdminRemoveModalBtn = document.getElementById('cancelAdminRemoveModalBtn');
    const adminRemovePostId = document.getElementById('adminRemovePostId');
    const adminRemoveReturnPage = document.getElementById('adminRemoveReturnPage');
    const adminRemovePostSubtitle = document.getElementById('adminRemovePostSubtitle');
    const adminPresetReasonSelect = document.getElementById('adminPresetReasonSelect');
    const adminModReasonInput = document.getElementById('adminModReasonInput');

    function closeAdminRemoveModal() {
      if (adminRemoveModal) {
        adminRemoveModal.classList.add('is-hidden');
      }
    }

    document.addEventListener('click', function (e) {
      const btn = e.target.closest('.open-admin-remove-modal-btn');
      if (!btn || !adminRemoveModal) return;

      const postId = btn.dataset.postId || '';
      const postTitle = btn.dataset.postTitle || 'this listing';
      const defaultReason = btn.dataset.defaultReason || '';
      const returnPage = btn.dataset.returnPage || 'admin';

      if (adminRemovePostId) adminRemovePostId.value = postId;
      if (adminRemoveReturnPage) adminRemoveReturnPage.value = returnPage;
      if (adminRemovePostSubtitle) {
        adminRemovePostSubtitle.textContent = 'Listing: "' + postTitle + '" — enter a required reason note.';
      }
      if (adminPresetReasonSelect) {
        adminPresetReasonSelect.value = '';
      }
      if (adminModReasonInput) {
        adminModReasonInput.value = defaultReason;
      }

      adminRemoveModal.classList.remove('is-hidden');
      if (adminModReasonInput) {
        setTimeout(function () { adminModReasonInput.focus(); }, 20);
      }
    });

    if (adminPresetReasonSelect && adminModReasonInput) {
      adminPresetReasonSelect.addEventListener('change', function () {
        if (this.value !== '') {
          adminModReasonInput.value = this.value;
          adminModReasonInput.focus();
        }
      });
    }

    if (closeAdminRemoveModalBtn) {
      closeAdminRemoveModalBtn.addEventListener('click', closeAdminRemoveModal);
    }
    if (cancelAdminRemoveModalBtn) {
      cancelAdminRemoveModalBtn.addEventListener('click', closeAdminRemoveModal);
    }
    if (adminRemoveModal) {
      adminRemoveModal.addEventListener('click', function (e) {
        if (e.target === adminRemoveModal) {
          closeAdminRemoveModal();
        }
      });
    }

    const noticePopupModal = document.getElementById('noticePopupModal');
    const closeNoticePopupBtn = document.getElementById('closeNoticePopupBtn');
    const okNoticePopupBtn = document.getElementById('okNoticePopupBtn');

    function hideNoticePopup() {
      if (noticePopupModal) {
        noticePopupModal.classList.add('is-hidden');
      }
    }

    if (closeNoticePopupBtn) {
      closeNoticePopupBtn.addEventListener('click', hideNoticePopup);
    }
    if (okNoticePopupBtn) {
      okNoticePopupBtn.addEventListener('click', hideNoticePopup);
    }
    if (noticePopupModal) {
      noticePopupModal.addEventListener('click', function (e) {
        if (e.target === noticePopupModal) {
          hideNoticePopup();
        }
      });
    }

    const guidelinesModal = document.getElementById('guidelinesModal');
    const openGuidelinesBtn = document.getElementById('openGuidelinesModalBtn');
    const closeGuidelinesBtn = document.getElementById('closeGuidelinesModalBtn');
    const doneGuidelinesBtn = document.getElementById('doneGuidelinesBtn');

    function openGuidelinesModal() {
      if (guidelinesModal) {
        guidelinesModal.classList.remove('is-hidden');
      }
    }

    function closeGuidelinesModal() {
      if (guidelinesModal) {
        guidelinesModal.classList.add('is-hidden');
      }
    }

    if (openGuidelinesBtn) {
      openGuidelinesBtn.addEventListener('click', openGuidelinesModal);
    }
    if (closeGuidelinesBtn) {
      closeGuidelinesBtn.addEventListener('click', closeGuidelinesModal);
    }
    if (doneGuidelinesBtn) {
      doneGuidelinesBtn.addEventListener('click', closeGuidelinesModal);
    }

    const pricedCheck = document.getElementById('pricedOnlyCheck');
    const sortBySelect = document.getElementById('sortBySelect');
    const typeChecks = document.querySelectorAll('.type-checkbox');

    function syncPriceSort() {
      if (!pricedCheck || !sortBySelect) return;
      const checkedTypes = Array.from(typeChecks).filter(c => c.checked).map(c => c.value);
      const onlyBudgetSell = (checkedTypes.length === 1 && checkedTypes[0] === 'Budget Sell');
      const allowPriceSort = pricedCheck.checked || onlyBudgetSell;

      Array.from(sortBySelect.options).forEach(opt => {
        if (opt.value === 'price_low' || opt.value === 'price_high') {
          opt.disabled = !allowPriceSort;
        }
      });

      if (!allowPriceSort && (sortBySelect.value === 'price_low' || sortBySelect.value === 'price_high')) {
        sortBySelect.value = 'newest';
      }
    }

    if (pricedCheck) {
      pricedCheck.addEventListener('change', syncPriceSort);
      typeChecks.forEach(c => c.addEventListener('change', syncPriceSort));
    }

    const listingTypeSelect = document.getElementById('listingTypeSelect');
    const offerInput = document.getElementById('offerInput');
    const offerLabelText = document.getElementById('offerLabelText');

    function syncOfferPrompt() {
      if (!listingTypeSelect || !offerInput) return;
      const val = listingTypeSelect.value;

      if (val === 'Budget Sell') {
        if (offerLabelText) offerLabelText.innerHTML = 'PRICE (OPTIONAL SWAP NOTE) <span class="req-star">*</span>';
        offerInput.placeholder = 'e.g., PHP 75 (or swap for RJ45 connectors)';
        offerInput.required = true;
      } else if (val === 'For Trade') {
        if (offerLabelText) offerLabelText.innerHTML = 'TRADE OFFER <span class="req-star">*</span>';
        offerInput.placeholder = 'e.g., Swap for breadboard parts or cutter blades';
        offerInput.required = true;
      } else {
        if (offerLabelText) offerLabelText.innerHTML = 'FREEBIE NOTE (OPTIONAL)';
        offerInput.placeholder = 'Optional: e.g., Free for fellow PUP students';
        offerInput.required = false;
      }
    }

    if (listingTypeSelect) {
      listingTypeSelect.addEventListener('change', syncOfferPrompt);
      syncOfferPrompt();
    }

    const tagInputs = () => Array.from(document.querySelectorAll('.scrap-tag-input'));
    const tagCounterEl = document.getElementById('tagSelectedCounter');
    const customTagInput = document.getElementById('customTagInput');
    const addCustomTagBtn = document.getElementById('addCustomTagBtn');
    const customTagsList = document.getElementById('customTagsList');
    const dropzoneEl = document.getElementById('scrapDropzone');
    const fileInputEl = document.getElementById('itemImageInput');

    function syncTagChips() {
      const inputs = tagInputs();
      let selectedCount = 0;

      inputs.forEach(input => {
        const chip = input.closest('.toggle-chip');
        if (input.checked) {
          selectedCount++;
          if (chip) chip.classList.add('is-selected');
        } else {
          if (chip) chip.classList.remove('is-selected');
        }
      });

      if (tagCounterEl) {
        tagCounterEl.textContent = selectedCount + ' selected';
      }
    }

    document.addEventListener('change', function (e) {
      if (e.target && e.target.classList.contains('scrap-tag-input')) {
        syncTagChips();
      }
    });

    function addCustomTag() {
      if (!customTagInput || !customTagsList) return;
      const val = customTagInput.value.trim();
      if (!val) return;

      const exists = tagInputs().some(inp => inp.value.toLowerCase() === val.toLowerCase());
      if (!exists) {
        const chip = document.createElement('label');
        chip.className = 'toggle-chip is-selected';

        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.name = 'tags[]';
        cb.value = val;
        cb.checked = true;
        cb.className = 'scrap-tag-input';

        const span = document.createElement('span');
        span.textContent = val;

        chip.appendChild(cb);
        chip.appendChild(span);
        customTagsList.appendChild(chip);
      }

      customTagInput.value = '';
      syncTagChips();
    }

    if (addCustomTagBtn) {
      addCustomTagBtn.addEventListener('click', addCustomTag);
    }
    if (customTagInput) {
      customTagInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          addCustomTag();
        }
      });
    }

    if (dropzoneEl && fileInputEl) {
      ['dragenter', 'dragover'].forEach(evtName => {
        dropzoneEl.addEventListener(evtName, function (e) {
          e.preventDefault();
          e.stopPropagation();
          dropzoneEl.classList.add('is-dragover');
        });
      });

      ['dragleave', 'drop'].forEach(evtName => {
        dropzoneEl.addEventListener(evtName, function (e) {
          e.preventDefault();
          e.stopPropagation();
          dropzoneEl.classList.remove('is-dragover');
        });
      });

      dropzoneEl.addEventListener('drop', function (e) {
        const dt = e.dataTransfer;
        if (dt && dt.files && dt.files.length > 0) {
          fileInputEl.files = dt.files;
          fileInputEl.dispatchEvent(new Event('change'));
        }
      });
    }

    const postScrapForm = document.getElementById('postScrapForm');
    const detailsConfirmModal = document.getElementById('listingDetailsConfirmModal');
    const closeDetailsConfirmBtn = document.getElementById('closeDetailsConfirmBtn');
    const backToEditListingBtn = document.getElementById('backToEditListingBtn');
    const confirmPublishListingBtn = document.getElementById('confirmPublishListingBtn');

    let bypassDetailsConfirm = false;

    function closeDetailsConfirmModal() {
      if (detailsConfirmModal) {
        detailsConfirmModal.classList.add('is-hidden');
      }
    }

    function showPostValidationMessage(message, focusTarget) {
      if (focusTarget && typeof focusTarget.scrollIntoView === 'function') {
        focusTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      if (focusTarget && typeof focusTarget.focus === 'function') {
        try { focusTarget.focus({ preventScroll: true }); } catch (err) {}
      }
      if (typeof window.showConfirmModal === 'function') {
        window.showConfirmModal({
          title: 'Missing Required Field',
          message: message,
          confirmText: 'OK',
          buttonClass: 'btn-maroon',
          showCancel: false,
          onConfirm: function () {}
        });
      } else {
        alert(message);
      }
    }

    if (postScrapForm && detailsConfirmModal) {
      postScrapForm.addEventListener('submit', function (e) {
        if (bypassDetailsConfirm) {
          bypassDetailsConfirm = false;
          return;
        }

        const titleEl = document.getElementById('postTitleInput');
        const spotEl = document.getElementById('meetupSpotSelect');
        const postedByEl = document.getElementById('postedByInput');
        const photoCount = (fileInputEl && fileInputEl.files) ? fileInputEl.files.length : 0;
        const titleVal = titleEl ? titleEl.value.trim() : '';
        const typeVal = listingTypeSelect ? listingTypeSelect.value : 'For Trade';
        const rawOfferVal = offerInput ? offerInput.value.trim() : '';
        const spotVal = spotEl ? spotEl.value.trim() : '';
        const postedByVal = postedByEl ? postedByEl.value.trim() : '';
        const checkedTagNames = tagInputs().filter(inp => inp.checked).map(inp => inp.value);

        if (photoCount === 0) {
          e.preventDefault();
          showPostValidationMessage('Please upload at least one photo of your scrap material before publishing.', dropzoneEl);
          return;
        }

        if (titleVal === '') {
          e.preventDefault();
          showPostValidationMessage('Please enter an item title.', titleEl);
          return;
        }

        if (typeVal !== 'Freebie' && rawOfferVal === '') {
          e.preventDefault();
          const msg = (typeVal === 'Budget Sell')
            ? 'Please enter a price or swap note for your Budget Sell listing.'
            : 'Please enter a trade offer for your For Trade listing.';
          showPostValidationMessage(msg, offerInput);
          return;
        }

        if (spotVal === '') {
          e.preventDefault();
          showPostValidationMessage('Please select a campus meetup spot.', spotEl);
          return;
        }

        if (checkedTagNames.length === 0) {
          e.preventDefault();
          const tagBox = document.querySelector('.tag-builder-box');
          showPostValidationMessage('Please select or add at least one tag.', tagBox || customTagInput);
          return;
        }

        if (postedByVal === '') {
          e.preventDefault();
          showPostValidationMessage('Please enter who is posting this listing.', postedByEl);
          return;
        }

        e.preventDefault();

        const offerVal = rawOfferVal !== ''
          ? rawOfferVal
          : ((typeVal === 'Freebie') ? 'Free for campus pickup' : 'Message for details');

        const notesEl = document.getElementById('descriptionTextarea');
        const notesVal = notesEl ? notesEl.value.trim() : '';

        document.getElementById('confirmTitleVal').textContent = titleVal;
        document.getElementById('confirmTypeVal').textContent = typeVal;
        document.getElementById('confirmOfferVal').textContent = offerVal;
        document.getElementById('confirmSpotVal').textContent = spotVal;
        document.getElementById('confirmPostedByVal').textContent = postedByVal;
        document.getElementById('confirmTagsVal').textContent = checkedTagNames.join(', ');
        document.getElementById('confirmPhotosVal').textContent = photoCount + (photoCount === 1 ? ' photo' : ' photos');
        document.getElementById('confirmNotesVal').textContent = notesVal !== '' ? notesVal : 'No extra notes added.';

        detailsConfirmModal.classList.remove('is-hidden');
      });
    }

    if (closeDetailsConfirmBtn) {
      closeDetailsConfirmBtn.addEventListener('click', closeDetailsConfirmModal);
    }
    if (backToEditListingBtn) {
      backToEditListingBtn.addEventListener('click', closeDetailsConfirmModal);
    }
    if (confirmPublishListingBtn && postScrapForm) {
      confirmPublishListingBtn.addEventListener('click', function () {
        bypassDetailsConfirm = true;
        closeDetailsConfirmModal();
        if (typeof postScrapForm.requestSubmit === 'function') {
          postScrapForm.requestSubmit();
        } else {
          postScrapForm.submit();
        }
      });
    }

    const editScrapForm = document.getElementById('editScrapForm');
    const editScrapSection = document.getElementById('editScrapSection');
    const editPhotoCountBadge = document.getElementById('editPhotoCountBadge');
    const removePhotoChecks = () => Array.from(document.querySelectorAll('.edit-remove-photo-check'));

    function getRemainingEditPhotoCount() {
      const existingTotal = editScrapSection ? parseInt(editScrapSection.dataset.existingCount || '0', 10) : 0;
      const removedCount = removePhotoChecks().filter(cb => cb.checked).length;
      const newCount = (fileInputEl && fileInputEl.files) ? fileInputEl.files.length : 0;
      const keptExisting = Math.max(0, existingTotal - removedCount);
      return keptExisting + newCount;
    }

    function syncEditPhotoState() {
      removePhotoChecks().forEach(cb => {
        const card = cb.closest('.toggle-chip');
        if (card) {
          card.classList.toggle('is-selected', cb.checked);
        }
      });
      if (editPhotoCountBadge) {
        const totalAfter = getRemainingEditPhotoCount();
        editPhotoCountBadge.textContent = totalAfter + ' photo(s) after save';
      }
    }

    if (editScrapForm) {
      document.addEventListener('change', function (e) {
        if ((e.target && e.target.classList.contains('edit-remove-photo-check')) || e.target === fileInputEl) {
          syncEditPhotoState();
        }
      });

      editScrapForm.addEventListener('submit', function (e) {
        if (getRemainingEditPhotoCount() === 0) {
          e.preventDefault();
          showPostValidationMessage(
            'Your listing needs at least one photo. Uncheck a photo to keep it or upload a new photo first.',
            dropzoneEl || editScrapSection
          );
        }
      });

      syncEditPhotoState();
    }

    syncTagChips();
  </script>
</body>
</html>
