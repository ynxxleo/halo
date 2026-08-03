if(localStorage.getItem('haloAdmin')!=='true')location.replace('admin-login.html');

document.querySelectorAll('a[href="admin-login.html"]').forEach(link=>link.addEventListener('click',()=>localStorage.removeItem('haloAdmin')));
document.querySelectorAll('.admin-search').forEach(input=>input.addEventListener('input',()=>{
  const query=input.value.trim().toLowerCase();
  document.querySelectorAll('.admin-table-wrap tbody tr').forEach(row=>{
    row.hidden=query&&!row.textContent.toLowerCase().includes(query);
  });
}));
document.querySelectorAll('.admin-table-wrap tbody tr').forEach(row=>{
  row.addEventListener('click',event=>{
    if(event.target.closest('button,a,input'))return;
    document.querySelectorAll('.admin-table-wrap tbody tr').forEach(item=>item.classList.remove('selected'));
    row.classList.add('selected');
  });
});
