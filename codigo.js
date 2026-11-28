$(function(){
  $('#formLogin').on('submit', function(e){
    e.preventDefault();
    var usuario = $.trim($("#usuario").val());
    var password = $.trim($("#password").val());

    if(!usuario || !password){
      Swal.fire({ icon:'warning', title:'Debe ingresar un usuario y/o password' });
      return;
    }

    $.ajax({
      url: "bd/login.php",
      type: "POST",
      dataType: "json",
      data: { usuario: usuario, password: password },
      success: function(resp){
        if(resp && resp.ok === true){
          Swal.fire({
            icon:'success',
            title:'¡Conexión exitosa!',
            confirmButtonColor:'#3085d6',
            confirmButtonText:'Ingresar'
          }).then((result) => { if(result && (result.isConfirmed || result.value)){
              window.location.href = "dashboard/index.php";
            }
          });
        }else{
          var msg = (resp && resp.msg) ? resp.msg : 'No se pudo iniciar sesión';
          Swal.fire({ icon:'error', title: msg });
        }
      },
      error: function(xhr){
        Swal.fire({ icon:'error', title: 'Error de red o servidor' });
      }
    });
  });
});
