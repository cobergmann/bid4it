<?php
include_once ('header.php');
$oldInput = $_SESSION['oldInput'] ?? [];
unset($_SESSION['oldInput']);
$errors = $_SESSION['errors'] ?? [];
unset($_SESSION['errors']);

$oldAccountTypes = $oldInput['accountType'] ?? ['buyer'];
?>


<div class="container">
<h2 class="my-3">Register new account</h2>

<!-- Create auction form -->
<form method="POST" action="process_registration.php">
  <div class="form-group row">
    <label for="accountType" class="col-sm-2 col-form-label text-right">Registering as a:</label>
	<div class="col-sm-10">
	  <div class="form-check form-check-inline">
        <input class="form-check-input <?= isset($errors['accountType']) ? 'is-invalid' : '' ?>" type="checkbox" name="accountType[]" id="accountBuyer" <?= in_array('buyer', $oldAccountTypes, true) ? 'checked' : '' ?> value="buyer">
        <label class="form-check-label" for="accountBuyer">Buyer</label>
      </div>
      <div class="form-check form-check-inline">
        <input class="form-check-input <?= isset($errors['accountType']) ? 'is-invalid' : '' ?>" type="checkbox" name="accountType[]" id="accountSeller" <?= in_array('seller', $oldAccountTypes, true) ? 'checked' : '' ?> value="seller">
        <label class="form-check-label" for="accountSeller">Seller</label>
      </div>
      <small id="accountTypeHelp" class="form-text text-muted"><span class="text-danger">* Required.</span></small>
      <?php
      if (isset($errors['accountType'])) {
        echo '<div class="text-danger">'
          . htmlspecialchars($errors['accountType'])
          . '</div>';
      }
      ?>
	</div>
  </div>
  <div class="form-group row">
    <label for="firstName" class="col-sm-2 col-form-label text-right">First name</label>
	  <div class="col-sm-10">
      <input type="text" class="form-control <?= isset($errors['firstName']) ? 'is-invalid' : '' ?>" id="firstName" placeholder="firstName" name="firstName" maxlength="50" value="<?= ($oldInput['firstName'] ?? '') ? $oldInput['firstName'] : '' ?>">
      <small id="firstNameHelp" class="form-text text-muted"><span class="text-danger">* Required.</span></small>
      <?php
      if (isset($errors['firstName'])) {
        echo '<div class="invalid-feedback">'
          . htmlspecialchars($errors['firstName'])
          . '</div>';
      }
      ?>
	  </div>
  </div>
  <div class="form-group row">
    <label for="lastName" class="col-sm-2 col-form-label text-right">Last name</label>
	  <div class="col-sm-10">
      <input type="text" class="form-control <?= isset($errors['lastName']) ? 'is-invalid' : '' ?>" id="lastName" placeholder="lastName" name="lastName" maxlength="50" value="<?= $oldInput['lastName'] ?? '' ? $oldInput['lastName'] : '' ?>">
      <small id="lastNameHelp" class="form-text text-muted"><span class="text-danger">* Required.</span></small>
      <?php
      if (isset($errors['lastName'])) {
        echo '<div class="invalid-feedback">'
          . htmlspecialchars($errors['lastName'])
          . '</div>';
      }
      ?>
	  </div>
  </div>
  <div class="form-group row">
    <label for="username" class="col-sm-2 col-form-label text-right">Username</label>
	  <div class="col-sm-10">
      <input type="text" class="form-control <?= isset($errors['username']) ? 'is-invalid' : '' ?>" id="username" placeholder="Username" name="username" maxlength="64" value="<?= $oldInput['username'] ?? '' ? $oldInput['username'] : '' ?>">
      <small id="usernameHelp" class="form-text text-muted"><span class="text-danger">* Required.</span></small>
      <?php
      if (isset($errors['username'])) {
        echo '<div class="invalid-feedback">'
          . htmlspecialchars($errors['username'])
          . '</div>';
      }
      ?>
	  </div>
  </div>
  <div class="form-group row">
    <label for="email" class="col-sm-2 col-form-label text-right">Email</label>
	  <div class="col-sm-10">
      <input type="text" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" id="email" placeholder="Email" name="email" maxlength="255" value="<?= $oldInput['email'] ?? '' ? $oldInput['email'] : '' ?>">
      <small id="emailHelp" class="form-text text-muted"><span class="text-danger">* Required.</span></small>
      <?php
      if (isset($errors['email'])) {
        echo '<div class="invalid-feedback">'
          . htmlspecialchars($errors['email'])
          . '</div>';
      }
      ?>
	  </div>
  </div>
  <div class="form-group row">
    <label for="password" class="col-sm-2 col-form-label text-right">Password</label>
    <div class="col-sm-10">
      <input type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" id="password" placeholder="Password" name="password" minlength="8">
      <small id="passwordHelp" class="form-text text-muted"><span class="text-danger">* Required.</span></small>
      <?php
      if (isset($errors['password'])) {
        echo '<div class="invalid-feedback">'
          . htmlspecialchars($errors['password'])
          . '</div>';
      }
      ?>
    </div>
  </div>
  <div class="form-group row">
    <label for="passwordConfirmation" class="col-sm-2 col-form-label text-right">Repeat password</label>
    <div class="col-sm-10">
      <input type="password" class="form-control <?= isset($errors['passwordConfirmation']) ? 'is-invalid' : '' ?>" id="passwordConfirmation" placeholder="Enter password again" name="passwordConfirmation">
      <small id="passwordConfirmationHelp" class="form-text text-muted"><span class="text-danger">* Required.</span></small>
      <?php
      if (isset($errors['passwordConfirmation'])) {
        echo '<div class="invalid-feedback">'
          . htmlspecialchars($errors['passwordConfirmation'])
          . '</div>';
      }
      ?>
    </div>
  </div>
  <div class="form-group row">
    <button type="submit" class="btn btn-primary form-control">Register</button>
  </div>
</form>

<div class="text-center">Already have an account? <a href="" data-toggle="modal" data-target="#loginModal">Login</a>

</div>

<?php include_once ('footer.php') ?>
