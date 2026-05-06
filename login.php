<?php
session_start();
include "db_conn.php"; 

$error = "";
$what_system = "TRACKSYNC";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $loginID  = trim($_POST["LoginID"] ?? '');
    $password = trim($_POST["password"] ?? '');

    if ($loginID === '' || $password === '') {
        $error = "Please enter Login ID and Password.";
    } else {
        $hashedPassword = md5($password);

        $stmt = $pdoUser->prepare("
            SELECT * FROM kane_users_login
            WHERE LoginID = :loginID
              AND what_system = :what_system
              AND (
                    password = :password
                 OR password2 = :password
              )
            LIMIT 1
        ");

        $stmt->execute([
            ':loginID'     => $loginID,
            ':what_system' => $what_system,
            ':password'    => $hashedPassword
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // === SESSION SET (matches old system) ===
            $_SESSION['LoginID']      = $user['LoginID'];
            $_SESSION['EmployeeName'] = $user['EmployeeName'];
            $_SESSION['Department']   = $user['Department'];
            $_SESSION['phone']        = $user['phone'];
            $_SESSION['Role']         = $user['Role'];
            $_SESSION['content']      = $user['content'];
            $_SESSION['what_system']  = $what_system;

            // Redirect after login
            header("Location: dashboard.php");
            exit;
        } else {
            $error = "Invalid Login ID or Password.";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <title>Login - AIMS</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Bootstrap & FontAwesome -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">

  <!-- Google Font -->
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">

  <style>
  body {
    height: 100vh;
    background: #f5f6fa; 
    display: flex;
    justify-content: center;
    align-items: center;
    font-family: 'Poppins', sans-serif;
    transition: background 0.5s ease;
  }

  .card-login {
    border-radius: 1rem;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.15);
    animation: fadeInCard 1s forwards;
    width: 100%;
    max-width: 400px;
    padding: 2rem;
    background: #ffffff;
    backdrop-filter: blur(10px);
    border: 1px solid #e3e3e3;
    transition: background 0.5s ease, color 0.5s ease;
  }

  @keyframes fadeInCard {
    0% {opacity: 0; transform: translateY(20px);}
    100% {opacity: 1; transform: translateY(0);}
  }

  .btn-primary {
    background: #2575fc;
    border: none;
    transition: background 0.4s, transform 0.2s;
  }

  .btn-primary:hover {
    background: #1c5ed2;
    transform: translateY(-2px);
  }

  .form-control:focus {
    border-color: #4e73df;
    box-shadow: 0 0 5px #4e73df;
  }

  /* Dark Mode */
  .dark-mode {
    background: #1e1e1e;
  }

  .dark-mode .card-login {
    background: #2b2b2b;
    color: #fff;
    border: 1px solid rgba(255, 255, 255, 0.1);
  }

  .dark-mode input,
  .dark-mode label {
    color: white;
  }

  #themeToggle {
    position: absolute;
    top: 15px;
    right: 15px;
  }

  .toast-container {
    z-index: 1055;
  }

  /* Modal and Spinner */
  .modal-content {
    text-align: center;
  }
  
</style>

</head>

<body>
  <!-- Dark Mode Toggle -->
  <button class="btn btn-sm btn-outline-light" id="themeToggle">
    <i class="fa fa-moon"></i>
  </button>

  <div class="card card-login text-center">
    <!-- Logo + Branding -->
    <div class="text-center mb-4">
      <img src="img/AIMS.png" alt="TrackSync Logo" class="img-fluid" style="max-width:200px;">
    </div>

    <!-- Toast Error Message -->
    <div class="toast-container position-fixed top-0 end-0 p-3">
      <div id="errorToast" class="toast bg-danger text-white" role="alert">
        <div class="toast-body"><?= htmlspecialchars($error) ?></div>
      </div>
    </div>

    <form method="POST">
      <!-- Floating Labels -->
      <div class="form-floating mb-3">
        <input type="text" name="LoginID" class="form-control" id="floatingLoginID" placeholder="Login ID" required>
        <label for="floatingLoginID">Login ID</label>
      </div>

      <div class="input-group mb-3">
        <div class="form-floating flex-grow-1">
          <input type="password" name="password" id="password" class="form-control" placeholder="Password" required>
          <label for="password">Password</label>
        </div>
        <button type="button" class="btn btn-outline-secondary" onclick="togglePassword()">
          <i class="fa fa-eye"></i>
        </button>
      </div>

      <button type="submit" class="btn btn-primary w-100 mb-3" id="loginBtn">
        <i class="fas fa-sign-in-alt me-2"></i> Login
      </button>
    </form>

    <div class="text-center mt-4 small text-muted">
      &copy; 2025 KPPI | Version 1.0
    </div>
  </div>

  <!-- Loading Modal -->
  <div class="modal fade" id="loadingModal" tabindex="-1" aria-labelledby="loadingModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="loadingModalLabel">Logging In</h5>
        </div>
        <div class="modal-body text-center">
          <div class="spinner-border text-primary" role="status">
            <span class="visually-hidden">Loading...</span>
          </div>
          <p class="mt-3">Please wait while we log you in...</p>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap JS -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

  <script>
    // Show Toast if Error Exists
    <?php if ($error): ?>
      const toast = new bootstrap.Toast(document.getElementById('errorToast'));
      toast.show();
    <?php endif; ?>

    // Toggle Password Visibility
    function togglePassword() {
      const pass = document.getElementById('password');
      pass.type = pass.type === 'password' ? 'text' : 'password';
    }

    // Show Loading Modal on Form Submit
    document.getElementById('loginBtn').addEventListener('click', function(e) {
      // Prevent form submission immediately
      e.preventDefault();

      // Show the loading modal
      const loadingModal = new bootstrap.Modal(document.getElementById('loadingModal'));
      loadingModal.show();

      // After the modal appears, submit the form
      setTimeout(function() {
        document.querySelector('form').submit();
      }, 1000); // Adjust delay if needed for smoother transition
    });
  </script>
</body>
</html>
