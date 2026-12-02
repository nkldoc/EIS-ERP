<?PHP require_once("conf/config.php");
ob_start();     // Turn on output buffering
// Use the same PHP session as the rest of procure.
$user_name = $_SESSION["user_name"] ?? '';
$user_id = $_SESSION["user_id"] ?? null;
$dc_cost_id = $_SESSION["dc_cost_id"] ?? null;
$sp_emp_id = $_SESSION["sp_emp_id"] ?? null;

if (!$user_id) {
    echo '<script>window.location.href="/procure/access/signin.php";</script>';
    exit;
}

echo '<h1>' . htmlspecialchars((string) DOMAIN['th'], ENT_QUOTES, 'UTF-8')
    . ' :: ' . htmlspecialchars((string) $user_name, ENT_QUOTES, 'UTF-8') . '</h1>';
//exit();
?>
<!DOCTYPE html> 
<html> 
<head> 
<title> Java File Upload Servlet Example </title> 
</head> 
<body>

  <form method="post" action="fileuploadservlet" enctype="multipart/form-data">
    <input type="file" name="file" />
    <input type="submit" value="Upload" />
  </form>

    <!-- HTML5 Input Form Elements -->
    <input id="fileupload" type="file" name="fileupload" />
    <button id="upload-button" onclick="uploadFile()"> Upload </button>

    <!-- Ajax JavaScript File Upload Logic -->
    <script>
    async function uploadFile() {

    let formData = new FormData();
    formData.append("file", fileupload.files[0]);
    formData.append("dir", "D:\\ExportFile\\");
    await fetch('./FileUploadServletJson', {
      method: "POST",
      body: formData
    });
    alert('The file has been uploaded successfully.');
    }
    </script>
</body>
</html>
